(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    // Mobile navigation drawer toggle (accessible aria-expanded)
    var toggleBtn = document.querySelector('[data-cms-menu-toggle]');
    var drawer = document.querySelector('[data-cms-mobile-drawer]');
    if (toggleBtn && drawer) {
      toggleBtn.addEventListener('click', function () {
        var isOpen = drawer.classList.toggle('is-open');
        toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      });
    }

    // Auto-submit standard GET date/waitlist selector on Booking page (no polling, no REST dependency)
    var dateForm = document.querySelector('[data-cms-date-form]');
    if (dateForm) {
      var dateInput = dateForm.querySelector('input[type="date"]');
      var waitlistCheck = dateForm.querySelector('input[name="waitlist"]');
      if (dateInput) {
        dateInput.addEventListener('change', function () {
          if (dateInput.value) {
            dateForm.submit();
          }
        });
      }
      if (waitlistCheck) {
        waitlistCheck.addEventListener('change', function () {
          dateForm.submit();
        });
      }
    }
  });
})();
