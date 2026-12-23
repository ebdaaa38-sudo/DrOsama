import { useCallback, useEffect, useRef, useState } from 'react';
import { AlertTriangle, Download, Paperclip, Send, MessageSquare } from 'lucide-react';
import { authFetch } from '../lib/firebase';
import { formatDateTime, tr } from '../lib/i18n';
import type { ChatMessage, ConversationSummary, Lang, Profile } from '../lib/types';

interface MessagingPanelProps {
  lang: Lang;
  profile: Profile;
  patientId?: string;
}

export function MessagingPanel({ lang, profile, patientId }: MessagingPanelProps) {
  const [conversations, setConversations] = useState<ConversationSummary[]>([]);
  const [activeId, setActiveId] = useState<string | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [pendingAtt, setPendingAtt] = useState<{ id: string; originalName: string } | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const fileRef = useRef<HTMLInputElement>(null);

  const isPatient = profile.roleCode === 'patient';

  const loadConversations = useCallback(async () => {
    try {
      const res = await authFetch('/api/conversations');
      if (!res.ok) return;
      const data = await res.json();
      const list: ConversationSummary[] = data.conversations ?? [];
      setConversations(list);
      if (!activeId && list.length > 0) {
        setActiveId(list[0].id);
      }
    } catch {
      setError(tr(lang, 'تعذر تحميل المحادثات.', 'Unable to load conversations.'));
    } finally {
      setLoading(false);
    }
  }, [activeId, lang]);

  const loadMessages = useCallback(async (convId: string) => {
    try {
      const res = await authFetch(`/api/conversations/${convId}/messages`);
      if (!res.ok) return;
      const data = await res.json();
      setMessages(data.messages ?? []);
    } catch {
      // keep existing state cleanly
    }
  }, []);

  useEffect(() => {
    loadConversations();
  }, [loadConversations]);

  useEffect(() => {
    if (!activeId) return;
    loadMessages(activeId);
    const timer = window.setInterval(() => {
      loadMessages(activeId);
    }, 8000);
    return () => window.clearInterval(timer);
  }, [activeId, loadMessages]);

  const startConversation = async () => {
    setError('');
    try {
      const res = await authFetch('/api/conversations', {
        method: 'POST',
        body: JSON.stringify({
          patientId,
          subject: tr(lang, 'استشارة خاصة مع الطبيب', 'Private consultation inquiry'),
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر فتح المحادثة.', 'Unable to start conversation.'));
        return;
      }
      await loadConversations();
      setActiveId(data.conversation.id);
    } catch {
      setError(tr(lang, 'حدث خطأ أثناء فتح المحادثة.', 'Network error.'));
    }
  };

  const handleFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploading(true);
    setError('');
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('category', 'message_attachment');
      const activeConv = conversations.find((c) => c.id === activeId);
      if (activeConv?.patientId) fd.append('patientId', activeConv.patientId);
      const res = await authFetch('/api/attachments', { method: 'POST', body: fd });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تم رفض الملف.', 'File upload rejected.'));
        return;
      }
      setPendingAtt({ id: data.attachment.id, originalName: data.attachment.originalName });
    } catch {
      setError(tr(lang, 'تعذر رفع المرفق.', 'Failed to upload attachment.'));
    } finally {
      setUploading(false);
      if (fileRef.current) fileRef.current.value = '';
    }
  };

  const handleDownload = async (attachmentId: string, filename: string) => {
    try {
      const res = await authFetch(`/api/attachments/${attachmentId}/download`);
      if (!res.ok) {
        setError(tr(lang, 'غير مصرح بتنزيل هذا الملف.', 'Download failed or unauthorized.'));
        return;
      }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch {
      setError(tr(lang, 'تعذر تنزيل الملف.', 'Unable to download attachment.'));
    }
  };

  const handleSend = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeId || (!body.trim() && !pendingAtt)) return;
    setSending(true);
    setError('');
    try {
      const res = await authFetch(`/api/conversations/${activeId}/messages`, {
        method: 'POST',
        body: JSON.stringify({
          body: body.trim() || tr(lang, 'تم إرفاق ملف طبي', 'Medical file attached'),
          attachmentId: pendingAtt?.id ?? null,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error || tr(lang, 'تعذر إرسال الرسالة.', 'Failed to send message.'));
        return;
      }
      setBody('');
      setPendingAtt(null);
      await loadMessages(activeId);
      await loadConversations();
    } catch {
      setError(tr(lang, 'حدث خطأ أثناء الإرسال.', 'Network error.'));
    } finally {
      setSending(false);
    }
  };

  return (
    <div className="space-y-4">
      {/* Emergency Disclaimer */}
      <div className="flex items-start gap-2.5 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs">
        <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5 text-amber-700" />
        <span>
          {tr(
            lang,
            'تنبيه طبي مهم: هذه المراسلات مخصصة للاستفسارات والمتابعة غير الطارئة فقط. في حالات الطوارئ الطبية يرجى التوجه لأقرب مستشفى أو الاتصال بالإسعاف فوراً.',
            'Important Notice: Secure messaging is strictly for non-emergency inquiries. In a medical emergency, please go to the nearest hospital immediately.'
          )}
        </span>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">{error}</div>
      )}

      <div className="grid lg:grid-cols-12 border border-slate-200 rounded-2xl bg-white overflow-hidden min-h-[520px]">
        {/* Conversation List */}
        <div className="lg:col-span-4 border-b lg:border-b-0 lg:border-e border-slate-200 flex flex-col">
          <div className="p-4 border-b border-slate-200 flex items-center justify-between">
            <h3 className="text-sm font-bold text-[#153B5B]">
              {tr(lang, 'المحادثات الخاصة', 'Private Conversations')}
            </h3>
            {isPatient && conversations.length === 0 && (
              <button
                onClick={startConversation}
                className="px-3 py-1.5 text-xs font-semibold rounded-lg bg-[#153B5B] text-white cursor-pointer"
              >
                {tr(lang, 'بدء محادثة', 'Start Chat')}
              </button>
            )}
          </div>
          <div className="flex-1 divide-y divide-slate-100 overflow-y-auto max-h-[460px]">
            {loading ? (
              <div className="p-5 text-xs text-slate-500">{tr(lang, 'جارٍ التحميل...', 'Loading...')}</div>
            ) : conversations.length === 0 ? (
              <div className="p-6 text-center text-xs text-slate-500 space-y-3">
                <MessageSquare className="w-8 h-8 mx-auto text-slate-300" />
                <p>{tr(lang, 'لا توجد محادثات حتى الآن.', 'No conversations yet.')}</p>
                {isPatient && (
                  <button
                    onClick={startConversation}
                    className="px-4 py-2 rounded-lg bg-[#2584B5] text-white font-semibold cursor-pointer"
                  >
                    {tr(lang, 'مراسلة الطبيب', 'Message Doctor')}
                  </button>
                )}
              </div>
            ) : (
              conversations.map((conv) => (
                <button
                  key={conv.id}
                  onClick={() => setActiveId(conv.id)}
                  className={`w-full text-start p-4 transition-colors cursor-pointer ${
                    activeId === conv.id ? 'bg-[#2584B5]/8' : 'hover:bg-slate-50'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2 mb-1">
                    <span className="text-sm font-semibold text-[#153B5B] truncate">
                      {isPatient ? tr(lang, 'عيادة د. أسامة الجبالي', 'Dr. Osama El-Gebaly Clinic') : conv.patientName}
                    </span>
                    {conv.unreadCount > 0 && (
                      <span className="font-data text-[11px] font-semibold text-white bg-[#2584B5] px-1.5 py-0.5 rounded">
                        {conv.unreadCount}
                      </span>
                    )}
                  </div>
                  <p className="text-xs text-slate-500 truncate">{conv.lastMessagePreview || tr(lang, 'محادثة جديدة', 'New conversation')}</p>
                  <p className="font-data text-[11px] text-slate-400 mt-1">{formatDateTime(conv.lastMessageAt, lang)}</p>
                </button>
              ))
            )}
          </div>
        </div>

        {/* Active Chat Thread */}
        <div className="lg:col-span-8 flex flex-col">
          {!activeId ? (
            <div className="flex-1 flex items-center justify-center p-8 text-sm text-slate-500">
              {tr(lang, 'اختر محادثة لعرض الرسائل.', 'Select a conversation to view messages.')}
            </div>
          ) : (
            <>
              <div className="flex-1 p-5 space-y-3 overflow-y-auto max-h-[400px] bg-[#F7FAFC]/60">
                {messages.length === 0 ? (
                  <p className="text-center text-xs text-slate-500 py-8">
                    {tr(lang, 'ابدأ بكتابة رسالتك أو إرفاق ملف طبي (PDF أو صورة).', 'Write a message or attach a PDF/image report.')}
                  </p>
                ) : (
                  messages.map((m) => {
                    const isMine = m.senderProfileId === profile.id;
                    return (
                      <div key={m.id} className={`flex flex-col ${isMine ? 'items-end' : 'items-start'}`}>
                        <div
                          className={`max-w-[82%] rounded-2xl px-4 py-2.5 text-sm leading-relaxed border ${
                            isMine
                              ? 'bg-[#153B5B] text-white border-[#153B5B]'
                              : 'bg-white text-[#153B5B] border-slate-200'
                          }`}
                        >
                          <p className={`text-[11px] mb-1 ${isMine ? 'text-white/70' : 'text-slate-500'}`}>
                            {m.senderName}
                          </p>
                          <p className="whitespace-pre-wrap">{m.body}</p>
                          {m.attachmentId && m.attachmentName && (
                            <button
                              type="button"
                              onClick={() => handleDownload(m.attachmentId!, m.attachmentName!)}
                              className={`mt-2 inline-flex items-center gap-1.5 text-xs underline cursor-pointer ${
                                isMine ? 'text-[#7BE0D4]' : 'text-[#2584B5]'
                              }`}
                            >
                              <Download className="w-3.5 h-3.5" />
                              {m.attachmentName}
                            </button>
                          )}
                        </div>
                        <span className="font-data text-[10px] text-slate-400 mt-1 px-1">
                          {formatDateTime(m.createdAt, lang)}
                          {isMine && (
                            <>
                              {' · '}
                              {(isPatient ? m.isReadByDoctor : m.isReadByPatient)
                                ? tr(lang, 'مقروءة', 'Read')
                                : tr(lang, 'تم الإرسال', 'Sent')}
                            </>
                          )}
                        </span>
                      </div>
                    );
                  })
                )}
              </div>

              <form onSubmit={handleSend} className="p-4 border-t border-slate-200 bg-white space-y-2">
                {pendingAtt && (
                  <div className="flex items-center justify-between px-3 py-1.5 rounded-lg bg-[#36A89A]/10 text-xs text-[#153B5B]">
                    <span className="truncate">{pendingAtt.originalName}</span>
                    <button
                      type="button"
                      onClick={() => setPendingAtt(null)}
                      className="text-rose-700 font-semibold ms-3 cursor-pointer"
                    >
                      {tr(lang, 'إزالة', 'Remove')}
                    </button>
                  </div>
                )}
                <div className="flex items-center gap-2">
                  <input
                    ref={fileRef}
                    type="file"
                    accept="application/pdf,image/jpeg,image/png,image/webp"
                    onChange={handleFileChange}
                    className="hidden"
                  />
                  <button
                    type="button"
                    onClick={() => fileRef.current?.click()}
                    disabled={uploading}
                    title={tr(lang, 'إرفاق PDF أو صورة (بحد أقصى 8MB)', 'Attach PDF or image (max 8MB)')}
                    className="p-2.5 rounded-lg border border-slate-300 text-slate-600 hover:text-[#153B5B] hover:bg-slate-50 cursor-pointer disabled:opacity-50"
                  >
                    <Paperclip className="w-4 h-4" />
                  </button>
                  <input
                    value={body}
                    onChange={(e) => setBody(e.target.value)}
                    placeholder={tr(lang, 'اكتب رسالتك هنا...', 'Type your message...')}
                    className="flex-1 px-3.5 py-2.5 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#2584B5]"
                  />
                  <button
                    type="submit"
                    disabled={sending || uploading}
                    className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-lg bg-[#153B5B] hover:bg-[#0F2B44] text-white text-sm font-semibold cursor-pointer disabled:opacity-60"
                  >
                    <Send className="w-4 h-4" />
                    <span className="hidden sm:inline">{tr(lang, 'إرسال', 'Send')}</span>
                  </button>
                </div>
              </form>
            </>
          )}
        </div>
      </div>
    </div>
  );
}
