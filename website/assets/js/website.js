/**
 * MyJustDial website - front-end behaviour.
 * Plain JavaScript, no libraries. Sections:
 *   1 Navigation   2 Pop-up window   3 Shortcode forms   4 Category drop-downs
 *   5 Results view + save + phone   6 Promo slider   7 Auto-submit selects
 * window.MJD.formEndpoint is printed by layout.php (URL of form-submit.php).
 */
(function () {
  'use strict';

  var $ = function (selector, scope) { return (scope || document).querySelector(selector); };
  var $$ = function (selector, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(selector)); };

  document.addEventListener('click', function (event) {
    var toggle = event.target.closest('.mjd-password-toggle');
    if (!toggle) return;
    var wrapper = toggle.closest('.mjd-password-wrap');
    var input = wrapper && wrapper.querySelector('input');
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    var icon = toggle.querySelector('i');
    if (icon) { icon.classList.toggle('fa-eye', !show); icon.classList.toggle('fa-eye-slash', show); }
  });

  // Keep the signup order summary synchronized with the server-priced billing cycle.
  document.querySelectorAll('.signup-summary').forEach(function (summary) {
    var form = summary.closest('.signup-card') && summary.closest('.signup-card').querySelector('.mjd-form');
    var cycle = form && form.querySelector('[name="billing_cycle"]');
    if (!cycle) return;
    var promoField = form.querySelector('[data-field="promo_code"]');
    var promoSlot = summary.closest('.signup-payment') && summary.closest('.signup-payment').querySelector('[data-promo-slot]');
    if (promoField && promoSlot) promoSlot.insertBefore(promoField, promoSlot.firstChild);
    function updateSummary() {
      var prices = {};
      try { prices = JSON.parse(summary.getAttribute('data-billing-prices') || '{}'); } catch (ignore) {}
      var selectedCycle = cycle.value.toLowerCase();
      var amount = Number(prices[selectedCycle]) || 0;
      var setupFee = Number(summary.getAttribute('data-setup-fee')) || 0;
      var money = summary.getAttribute('data-currency') + amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      var cycleLabel = summary.querySelector('[data-order-cycle]');
      var subtotal = summary.querySelector('[data-order-subtotal]');
      var total = summary.querySelector('[data-order-total]');
      if (cycleLabel) cycleLabel.textContent = cycle.options && cycle.options[cycle.selectedIndex] ? cycle.options[cycle.selectedIndex].text : selectedCycle;
      if (subtotal) subtotal.textContent = money;
      if (total) total.textContent = summary.getAttribute('data-currency') + (amount + setupFee).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    if (cycle.type === 'radio') {
      cycle = form.querySelectorAll('[name="billing_cycle"]');
      function updateSelected() {
        var selected = form.querySelector('[name="billing_cycle"]:checked');
        if (!selected) return;
        var original = cycle;
        cycle = selected;
        updateSummary();
        cycle = original;
      }
      cycle.forEach(function (radio) { radio.addEventListener('change', updateSelected); });
      updateSelected();
      var displayNames = { monthly:'Monthly', quarterly:'Quarterly', semiannually:'Semi-Annually', annually:'Annually', biennially:'Every two years', triennially:'Every three years' };
      var summaryPrices = {};
      try { summaryPrices = JSON.parse(summary.getAttribute('data-billing-prices') || '{}'); } catch (ignorePrices) {}
      cycle.forEach(function (radio) {
        var label = radio.closest('label');
        var text = label && label.querySelector('.mjd-choice-label');
        if (!text) return;
        var amount = Number(summaryPrices[radio.value]) || 0;
        var months = {monthly:1,quarterly:3,semiannually:6,annually:12,biennially:24,triennially:36};
        var baseline = Number(summaryPrices.monthly) * months[radio.value];
        var saving = baseline > amount ? Math.floor((baseline-amount)/baseline*100) : 0;
        text.textContent = (displayNames[radio.value] || radio.value) + ': ' + summary.getAttribute('data-currency') + amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + (saving ? ' (Save '+saving+'%)' : '');
      });
      return;
    }
    cycle.addEventListener('change', updateSummary);
    updateSummary();
  });

  /* ================= 1. Navigation (hamburger on small screens) ================= */
  var navToggle = $('.nav-toggle');
  var navList = $('#navList');
  if (navToggle && navList) {
    navToggle.addEventListener('click', function () {
      var open = navList.classList.toggle('is-open');
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      navToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    });
  }

  /* ================= 2. Pop-up window ================= */
  var modal = $('#mjdModal');
  var modalTitle = $('#mjdModalTitle');
  var modalBody = modal ? $('.mjd-modal-body', modal) : null;
  var lastFocus = null;

  /** First visible input of a container (skips hidden inputs and the spam-trap field). */
  function firstField(scope) {
    return $$('input:not([type=hidden]), select, textarea', scope).filter(function (el) { return !el.closest('.mjd-hp'); })[0] || null;
  }

  /** Show the pop-up with a title and (HTML string or node) content. */
  function openModal(title, content) {
    if (!modal) { return; }
    lastFocus = document.activeElement;
    modalTitle.textContent = title || '';
    modalBody.innerHTML = '';
    if (typeof content === 'string') { modalBody.innerHTML = content; } else { modalBody.appendChild(content); }
    modal.hidden = false;
    document.body.classList.add('modal-open');
    (firstField(modalBody) || $('.mjd-modal-close', modal)).focus();
  }

  function closeModal() {
    if (!modal || modal.hidden) { return; }
    modal.hidden = true;
    document.body.classList.remove('modal-open');
    modalBody.innerHTML = '';
    if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
  }

  if (modal) {
    modal.addEventListener('click', function (event) { if (event.target.closest('[data-close]')) { closeModal(); } });
    document.addEventListener('keydown', function (event) {
      if (modal.hidden) { return; }
      if (event.key === 'Escape') { closeModal(); return; }
      if (event.key === 'Tab') {                       // keep keyboard focus inside the pop-up
        var items = $$('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select, textarea', modal)
          .filter(function (el) { return el.offsetParent !== null; });
        if (!items.length) { return; }
        var firstItem = items[0], lastItem = items[items.length - 1];
        if (event.shiftKey && document.activeElement === firstItem) { event.preventDefault(); lastItem.focus(); }
        else if (!event.shiftKey && document.activeElement === lastItem) { event.preventDefault(); firstItem.focus(); }
      }
    });
  }

  /** Links with data-modal-form="form_name" load that shortcode form into the pop-up. */
  document.addEventListener('click', function (event) {
    var link = event.target.closest('[data-modal-form]');
    if (link && !(event.ctrlKey || event.metaKey || event.shiftKey)) {
      event.preventDefault();
      var url = window.MJD.formEndpoint + '?action=render&form=' + encodeURIComponent(link.getAttribute('data-modal-form'));
      if (link.getAttribute('data-member-id')) { url += '&member=' + encodeURIComponent(link.getAttribute('data-member-id')); }
      if (link.getAttribute('data-plan')) { url += '&plan=' + encodeURIComponent(link.getAttribute('data-plan')); }
      openModal(link.getAttribute('data-modal-title'), '<p class="mjd-loading">Loading&hellip;</p>');
      fetch(url, { credentials: 'same-origin' })
        .then(function (response) { if (!response.ok) { throw new Error('load'); } return response.text(); })
        .then(function (html) { modalBody.innerHTML = html; var f = firstField(modalBody); if (f) { f.focus(); } })
        .catch(function () { modalBody.innerHTML = '<div class="mjd-notice">The form could not be loaded. Please try again.</div>'; });
      return;
    }
    // Static notices (Terms, Privacy, Reset password) come from <template id="tpl-NAME">.
    var info = event.target.closest('[data-modal-static]');
    if (info) {
      event.preventDefault();
      var tpl = $('#tpl-' + info.getAttribute('data-modal-static'));
      openModal(info.textContent.trim(), tpl ? tpl.innerHTML : '');
    }
  });

  /* ================= 3. Shortcode forms (AJAX submit, inline errors) ================= */
  document.addEventListener('submit', function (event) {
    var form = event.target.closest('form.mjd-form');
    if (!form) { return; }
    event.preventDefault();

    // Record the page the visitor is on (the pop-up itself is loaded from form-submit.php).
    if (form.elements.mjd_return) { form.elements.mjd_return.value = window.location.pathname + window.location.search; }

    var button = $('.mjd-submit-btn', form);
    var message = $('.mjd-form-msg', form);
    // clear the previous errors
    $$('.mjd-error', form).forEach(function (el) { el.textContent = ''; });
    $$('.has-error', form).forEach(function (el) { el.classList.remove('has-error'); });
    message.className = 'mjd-form-msg'; message.textContent = '';
    if (button) { button.disabled = true; }

    function showError(text) {
      message.className = 'mjd-form-msg is-error'; message.textContent = text || 'Something went wrong. Please try again.';
      if (button) button.disabled = false;
    }
    function verifyPayment(response) {
      var data = new FormData(form);
      data.set('mjd_payment_action', 'verify');
      data.set('razorpay_payment_id', response.razorpay_payment_id);
      data.set('razorpay_order_id', response.razorpay_order_id);
      data.set('razorpay_signature', response.razorpay_signature);
      return fetch(window.MJD.formEndpoint, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); }).then(function (result) {
          if (result.ok && result.redirect) { window.location.assign(result.redirect); return; }
          showError(result.message || 'Payment was received, but account creation could not be confirmed. Please contact support.');
        });
    }

    var captchaV3 = $('.mjd-recaptcha-v3', form);
    var captchaReady = Promise.resolve();
    if (captchaV3) {
      if (!window.grecaptcha || !window.grecaptcha.ready) {
        showError('reCAPTCHA is still loading. Please wait a moment and try again.');
        return;
      }
      captchaReady = new Promise(function (resolve, reject) {
        window.grecaptcha.ready(function () {
          window.grecaptcha.execute(captchaV3.getAttribute('data-sitekey'), { action: 'public_form_submit' })
            .then(function (token) {
              $('input[name="g-recaptcha-response"]', captchaV3).value = token;
              resolve();
            }).catch(reject);
        });
      });
    }
    captchaReady.then(function () {
      return fetch(window.MJD.formEndpoint, {
        method: 'POST', body: new FormData(form), credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      });
    })
      .then(function (response) { return response.json(); })
      .then(function (result) {
        if (result.ok) {
          if (result.payment) {
            if (typeof window.Razorpay !== 'function') { showError('Payment checkout could not load. Please refresh and try again.'); return; }
            var checkout = new window.Razorpay({
              key: result.payment.key, amount: result.payment.amount, currency: result.payment.currency,
              name: result.payment.name, description: result.payment.description, order_id: result.payment.order_id,
              prefill: result.payment.prefill,
              handler: function (response) { verifyPayment(response).catch(function () { showError('We could not verify the payment response. Please contact support before paying again.'); }); },
              modal: { ondismiss: function () { if (button) button.disabled = false; } }
            });
            checkout.on('payment.failed', function (failure) { showError((failure.error && failure.error.description) || 'Payment failed. Please try again.'); });
            checkout.open(); return;
          }
          if (result.redirect) { window.location.assign(result.redirect); return; }
          if (form.getAttribute('data-form') === 'contact_form' || form.closest('.contact-page')) {
            form.reset(); message.className = 'mjd-form-msg is-success'; message.textContent = result.message || 'Thank you! Your message has been sent.';
            if (window.grecaptcha && window.grecaptcha.reset && form.querySelector('.g-recaptcha')) { window.grecaptcha.reset(); }
            if (button) button.disabled = false;
            return;
          }
          showThanks(form, result.message);
          if (result.reload) { setTimeout(function () { window.location.reload(); }, 700); }
          return;
        }
        var firstBad = null;
        Object.keys(result.errors || {}).forEach(function (name) {
          var holder = $('.mjd-error[data-for="' + name + '"]', form);
          if (holder) {
            holder.textContent = result.errors[name];
            var wrap = holder.closest('.mjd-field');
            if (wrap) { wrap.classList.add('has-error'); }
            firstBad = firstBad || firstField(wrap || form);
          }
        });
        if (result.message) { message.className = 'mjd-form-msg is-error'; message.textContent = result.message; }
        if (form.querySelector('.g-recaptcha') && window.grecaptcha && window.grecaptcha.reset) { window.grecaptcha.reset(); }
        if (firstBad) { firstBad.focus(); }
      })
      .catch(function () {
        message.className = 'mjd-form-msg is-error';
        message.textContent = 'Something went wrong. Please try again.';
        if (form.querySelector('.g-recaptcha') && window.grecaptcha && window.grecaptcha.reset) { window.grecaptcha.reset(); }
      })
      .then(function () { if (button && button.disabled) { button.disabled = false; } });
  });

  document.addEventListener('input', function (event) {
    if (event.target.matches('[name="review_description"]')) {
      var wrap = event.target.closest('.mjd-review-text-wrap');
      if (wrap) {
        var value = event.target.value.trim();
        var words = value ? value.split(/\s+/).length : 0;
        var wordCount = $('[data-word-count]', wrap), charCount = $('[data-char-count]', wrap);
        if (wordCount) wordCount.textContent = String(words);
        if (charCount) charCount.textContent = String(event.target.value.length);
      }
    }
    if (event.target.matches('.member-service-search')) {
      var picker = event.target.closest('.member-service-picker');
      var term = event.target.value.toLowerCase();
      $$('.member-service-options label', picker).forEach(function (label) { label.hidden = label.textContent.toLowerCase().indexOf(term) === -1; });
    }
  });
  document.addEventListener('change', function (event) {
    if (!event.target.matches('.member-service-options input[type="checkbox"]')) return;
    var picker = event.target.closest('.member-service-picker');
    var checked = $$('.member-service-options input[type="checkbox"]:checked', picker);
    var count = checked.length;
    var strong = $('.member-service-count strong', picker);
    if (strong) strong.textContent = String(count);
    var titleCount = $('.member-service-title-count', picker);
    if (titleCount) titleCount.textContent = String(count);
    var selected = $('.member-service-selected', picker);
    if (selected) {
      selected.replaceChildren();
      checked.forEach(function (checkbox) {
        var chip = document.createElement('span');
        chip.className = 'member-service-chip';
        chip.dataset.serviceId = checkbox.value;
        chip.appendChild(document.createTextNode(checkbox.parentElement.textContent.trim()));
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Remove ' + checkbox.parentElement.textContent.trim());
        remove.innerHTML = '&times;';
        chip.appendChild(remove);
        selected.appendChild(chip);
      });
    }
  });
  document.addEventListener('click', function (event) {
    var expandService = event.target.closest('.member-service-expand');
    if (expandService) {
      var group = expandService.closest('.member-service-group');
      var children = group && $('.member-service-children', group);
      if (children) {
        var expanded = expandService.getAttribute('aria-expanded') === 'true';
        expandService.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        children.hidden = expanded;
      }
      return;
    }
    var remove = event.target.closest('.member-service-chip button');
    if (!remove) return;
    var picker = remove.closest('.member-service-picker');
    var chip = remove.closest('.member-service-chip');
    var checkbox = picker && $('.member-service-options input[type="checkbox"][value="' + CSS.escape(chip.dataset.serviceId) + '"]', picker);
    if (checkbox) {
      checkbox.checked = false;
      checkbox.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });

  /** Replace the form with a thank-you message. */
  function showThanks(form, text) {
    var box = document.createElement('div');
    box.className = 'form-thanks';
    box.innerHTML = '<i class="fa fa-check-circle" aria-hidden="true"></i><p></p>';
    $('p', box).textContent = text || 'Thank you!';
    form.parentNode.replaceChild(box, form);
  }

  /* ================= 4. Category -> sub category drop-downs ================= */
  var category = $('#catSelect'), sub = $('#subSelect');
  if (category && sub) {
    var syncSub = function () {
      var chosen = category.value;
      $$('option[data-profession]', sub).forEach(function (option) {
        var show = chosen !== '' && option.getAttribute('data-profession') === chosen;
        option.hidden = !show; option.disabled = !show;
      });
      if (sub.selectedOptions[0] && sub.selectedOptions[0].disabled) { sub.value = ''; }
    };
    category.addEventListener('change', function () { sub.value = ''; syncSub(); });
    syncSub();
  }

  var searchCategory = $('#searchCat'), searchSub = $('#searchSub'), searchSubSub = $('#searchSubSub');
  if (searchCategory && searchSub && searchSubSub) {
    function syncSearchCategories(resetChildren) {
      if (resetChildren) { searchSub.value = ''; searchSubSub.value = ''; }
      var topId = searchCategory.value;
      $$('option[data-profession]', searchSub).forEach(function (option) {
        var visible = topId !== '' && option.dataset.profession === topId;
        option.hidden = !visible; option.disabled = !visible;
      });
      var subId = searchSub.value;
      $$('option[data-parent]', searchSubSub).forEach(function (option) {
        var visible = subId !== '' && option.dataset.parent === subId;
        option.hidden = !visible; option.disabled = !visible;
      });
      if (searchSub.selectedOptions[0] && searchSub.selectedOptions[0].disabled) searchSub.value = '';
      if (searchSubSub.selectedOptions[0] && searchSubSub.selectedOptions[0].disabled) searchSubSub.value = '';
    }
    searchCategory.addEventListener('change', function () { syncSearchCategories(true); });
    searchSub.addEventListener('change', function () { syncSearchCategories(false); });
    syncSearchCategories(false);
  }

  /* ================= 5. Results: list/grid view, save, phone ================= */
  var results = $('.results');
  var viewButtons = $$('.view-btn');
  var postList = $('.post-list');
  var viewTarget = results || postList;
  function setView(mode) {
    if (viewTarget) { viewTarget.classList.toggle('is-grid', mode === 'grid'); }
    viewButtons.forEach(function (b) {
      var active = b.getAttribute('data-view') === mode;
      b.classList.toggle('is-active', active); b.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    try { localStorage.setItem('mjd_view', mode); } catch (e) { /* storage may be blocked */ }
  }
  if (viewButtons.length) {
    var savedView = 'list';
    try { savedView = localStorage.getItem('mjd_view') || 'list'; } catch (e) { /* ignore */ }
    setView(savedView);
    viewButtons.forEach(function (b) { b.addEventListener('click', function () { setView(b.getAttribute('data-view')); }); });
  }

  // "SAVE" keeps favourite members in this browser (localStorage).
  var saved = [];
  try { saved = JSON.parse(localStorage.getItem('mjd_saved') || '[]'); } catch (e) { saved = []; }
  $$('[data-save-member]').forEach(function (btn) {
    var id = btn.getAttribute('data-save-member');
    var paint = function () { var on = saved.indexOf(id) > -1; btn.classList.toggle('is-saved', on); btn.setAttribute('aria-pressed', on ? 'true' : 'false'); };
    paint();
    btn.addEventListener('click', function () {
      var at = saved.indexOf(id);
      if (at > -1) { saved.splice(at, 1); } else { saved.push(id); }
      try { localStorage.setItem('mjd_saved', JSON.stringify(saved)); } catch (e) { /* ignore */ }
      paint();
    });
  });

  // "See Phone Number" shows the number only after the visitor asks for it.
  $$('[data-reveal-phone]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var phone = btn.getAttribute('data-reveal-phone');
      var link = document.createElement('a');
      link.className = btn.className; link.href = 'tel:' + phone.replace(/[^0-9+]/g, '');
      link.innerHTML = '<i class="fa fa-phone"></i> ';
      link.appendChild(document.createTextNode(phone));
      btn.parentNode.replaceChild(link, btn);
    });
  });

  /* ================= 6. Promo slider (Search Directory page) ================= */
  var promo = $('.promo');
  if (promo) {
    var slides = $$('.promo-slide', promo), dots = $$('.promo-dots button', promo), current = 0, timer = null;
    var show = function (index) {
      current = (index + slides.length) % slides.length;
      slides.forEach(function (s, i) { s.classList.toggle('is-active', i === current); });
      dots.forEach(function (d, i) { d.classList.toggle('is-active', i === current); });
    };
    var start = function () { stop(); timer = setInterval(function () { show(current + 1); }, 6000); };
    var stop = function () { if (timer) { clearInterval(timer); timer = null; } };
    dots.forEach(function (d, i) { d.addEventListener('click', function () { show(i); start(); }); });
    promo.addEventListener('mouseenter', stop);
    promo.addEventListener('mouseleave', start);
    show(0); start();
  }

  /* ================= 7. Selects that submit their form when changed ================= */
  $$('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () { select.form.submit(); });
  });

  /* Live directory suggestions for members and service categories. */
  var keywordInput = $('#kw'), suggestionBox = $('#directorySuggestions'), suggestionTimer = null, suggestionRequest = null;
  if (keywordInput && suggestionBox) {
    var closeSuggestions = function () { suggestionBox.hidden = true; keywordInput.setAttribute('aria-expanded', 'false'); };
    var addSuggestionGroup = function (title, rows, kind) {
      if (!rows.length) return;
      var heading = document.createElement('div'); heading.className = 'suggestion-heading'; heading.textContent = title; suggestionBox.appendChild(heading);
      rows.forEach(function (row) {
        var link = document.createElement('a'); link.className = 'suggestion-item';
        if (kind === 'member') {
          link.href = 'search.php?listing=' + encodeURIComponent(row.id);
          var img = document.createElement('img'); img.alt = '';
          img.src = row.photo ? (/^https?:\/\//i.test(row.photo) ? row.photo : (window.MJD.websiteBase || '') + '/' + row.photo.replace(/^\//, '')) : (window.MJD.websiteBase || '') + '/assets/images/avatar.svg';
          link.appendChild(img);
          var copy = document.createElement('span'); copy.className = 'suggestion-copy';
          var name = document.createElement('strong'); name.textContent = row.name; copy.appendChild(name);
          if (row.company) { var company = document.createElement('small'); company.textContent = row.company; copy.appendChild(company); }
          if (row.location) { var location = document.createElement('small'); location.textContent = row.location; copy.appendChild(location); }
          link.appendChild(copy);
        } else {
          link.href = 'search.php?' + (row.type === 'profession' ? 'category=' + encodeURIComponent(row.id) : (row.parent ? 'subsub=' : 'sub=') + encodeURIComponent(row.id));
          link.textContent = row.name;
        }
        suggestionBox.appendChild(link);
      });
    };
    keywordInput.addEventListener('input', function () {
      var term = keywordInput.value.trim();
      clearTimeout(suggestionTimer);
      if (suggestionRequest) suggestionRequest.abort();
      if (term.length < 2) { closeSuggestions(); return; }
      suggestionTimer = setTimeout(function () {
        suggestionRequest = new AbortController();
        fetch((window.MJD.suggestionsUrl || 'suggestions.php') + '?q=' + encodeURIComponent(term), { signal: suggestionRequest.signal, headers: { 'Accept': 'application/json' } })
          .then(function (response) { if (!response.ok) throw new Error('Suggestion request failed'); return response.json(); })
          .then(function (data) {
            suggestionBox.replaceChildren();
            addSuggestionGroup('Listings', data.members || [], 'member');
            addSuggestionGroup('Sub Categories', data.categories || [], 'category');
            if (!suggestionBox.childElementCount) { closeSuggestions(); return; }
            suggestionBox.hidden = false; keywordInput.setAttribute('aria-expanded', 'true');
          }).catch(function (error) { if (error.name !== 'AbortError') closeSuggestions(); });
      }, 180);
    });
    document.addEventListener('click', function (event) { if (!event.target.closest('.search-suggest-wrap')) closeSuggestions(); });
    keywordInput.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeSuggestions(); });
  }
}());
