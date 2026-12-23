import type { Request, Response, NextFunction } from 'express';
import Redis from 'ioredis';
import type { AuthRequest } from '../middleware/auth.ts';

let redisClient: Redis | null = null;
let redisInitAttempted = false;
let warnedInMemoryFallback = false;

const SLIDING_WINDOW_LUA = `
local key = KEYS[1]
local now = tonumber(ARGV[1])
local window = tonumber(ARGV[2])
local max_req = tonumber(ARGV[3])
local member = ARGV[4]

redis.call('ZREMRANGEBYSCORE', key, 0, now - window)
local count = redis.call('ZCARD', key)
if count >= max_req then
  return {0, count}
end
redis.call('ZADD', key, now, member)
redis.call('PEXPIRE', key, window)
return {1, count + 1}
`;

export function isRedisConfigured(): boolean {
  return Boolean(process.env['REDIS_URL']?.trim());
}

function getRedisClient(): Redis | null {
  if (!isRedisConfigured()) return null;
  if (!redisInitAttempted) {
    redisInitAttempted = true;
    try {
      const url = process.env['REDIS_URL']!.trim();
      redisClient = new Redis(url, {
        lazyConnect: true,
        maxRetriesPerRequest: 1,
        connectTimeout: 2500,
        commandTimeout: 1500,
        enableReadyCheck: false,
      });
      redisClient.on('error', (err) => {
        console.error('Redis rate-limiter error (falling back safely for current request):', err.message);
      });
    } catch (err) {
      console.error('Failed to initialize Redis client:', err);
      redisClient = null;
    }
  }
  return redisClient;
}

const memoryBuckets = new Map<string, number[]>();

function checkInMemoryLimit(key: string, maxRequests: number, windowMs: number): boolean {
  const now = Date.now();
  const recent = (memoryBuckets.get(key) ?? []).filter((ts) => now - ts < windowMs);
  if (recent.length >= maxRequests) {
    memoryBuckets.set(key, recent);
    return false;
  }
  recent.push(now);
  memoryBuckets.set(key, recent);
  return true;
}

export interface RateLimitOptions {
  namespace: string;
  maxRequests: number;
  windowMs: number;
  keyByUser?: boolean;
}

export function createDistributedRateLimiter(opts: RateLimitOptions) {
  return async (req: Request, res: Response, next: NextFunction): Promise<void> => {
    const authReq = req as AuthRequest;
    const ip = req.ip ?? req.socket.remoteAddress ?? 'unknown';
    const subject = opts.keyByUser && authReq.profile?.id ? `u:${authReq.profile.id}` : `ip:${ip}`;
    const key = `clinic:rl:${opts.namespace}:${subject}`;

    const client = getRedisClient();
    if (client) {
      try {
        if (client.status === 'wait') {
          await client.connect();
        }
        const now = Date.now();
        const member = `${now}-${Math.random().toString(36).slice(2, 10)}`;
        const result = (await client.eval(
          SLIDING_WINDOW_LUA,
          1,
          key,
          String(now),
          String(opts.windowMs),
          String(opts.maxRequests),
          member
        )) as [number, number];
        if (result[0] === 0) {
          res.setHeader('Retry-After', String(Math.ceil(opts.windowMs / 1000)));
          res.status(429).json({ error: 'Rate limit exceeded. Please wait before trying again.' });
          return;
        }
        next();
        return;
      } catch (err) {
        console.error('Redis eval failed, using local fallback:', err);
      }
    } else if (!warnedInMemoryFallback) {
      warnedInMemoryFallback = true;
      console.warn('REDIS_URL is not configured; using single-instance in-memory rate limiting.');
    }

    if (!checkInMemoryLimit(key, opts.maxRequests, opts.windowMs)) {
      res.setHeader('Retry-After', String(Math.ceil(opts.windowMs / 1000)));
      res.status(429).json({ error: 'Rate limit exceeded. Please wait before trying again.' });
      return;
    }
    next();
  };
}

export async function closeRateLimiterRedis(): Promise<void> {
  if (redisClient) {
    try {
      await redisClient.quit();
    } catch {
      redisClient.disconnect();
    }
    redisClient = null;
  }
}
