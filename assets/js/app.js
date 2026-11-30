document.addEventListener('DOMContentLoaded', () => {
  const toastNotify = document.getElementById('toastNotify');
  if (toastNotify) {
    const hideToast = () => {
      toastNotify.classList.add('is-leaving');
      setTimeout(() => {
        toastNotify.remove();
      }, 320);
    };
    requestAnimationFrame(() => {
      toastNotify.classList.add('is-visible');
    });
    const closeBtn = toastNotify.querySelector('[data-toast-close]');
    if (closeBtn) {
      closeBtn.addEventListener('click', hideToast);
    }
    setTimeout(hideToast, 4000);
  }

  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const message = el.getAttribute('data-confirm') || 'Emin misiniz?';
      if (typeof window.crmConfirm === 'function') {
        e.preventDefault();
        e.stopPropagation();
        window.crmConfirm(message, { title: 'Emin misin?', okLabel: 'Evet, sil' }).then((ok) => {
          if (!ok) return;
          const formId = el.getAttribute('form');
          if (formId) {
            const f = document.getElementById(formId);
            if (f) f.submit();
            return;
          }
          const form = el.closest('form');
          if (form) form.submit();
        });
        return;
      }
      if (!confirm(message)) {
        e.preventDefault();
      }
    });
  });

  const incentiveBar = document.getElementById('incentiveBar');
  const incentiveClose = document.getElementById('incentiveBarClose');
  if (incentiveBar && incentiveClose) {
    incentiveClose.addEventListener('click', () => {
      incentiveBar.hidden = true;
      document.body.classList.remove('has-incentive-bar');
      try {
        localStorage.setItem('hg_incentive_closed', '1');
      } catch (e) {}
    });
  }

  const filterToggle = document.getElementById('filterToggle');
  const filterPanel = document.getElementById('filterPanel');
  const filterBackdrop = document.getElementById('filterBackdrop');
  const filterClose = document.getElementById('filterClose');
  if (filterToggle && filterPanel) {
    const setFilterOpen = (open) => {
      filterPanel.classList.toggle('is-open', open);
      filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('filter-popup-open', open);
      if (filterBackdrop) {
        filterBackdrop.hidden = !open;
        filterBackdrop.classList.toggle('is-visible', open);
      }
    };

    filterToggle.addEventListener('click', () => {
      setFilterOpen(!filterPanel.classList.contains('is-open'));
    });
    filterClose?.addEventListener('click', () => setFilterOpen(false));
    filterBackdrop?.addEventListener('click', () => setFilterOpen(false));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && filterPanel.classList.contains('is-open')) {
        setFilterOpen(false);
      }
    });
  }

  const initLocationSelects = (root) => {
    if (!root) return;
    const api = root.getAttribute('data-lokasyon-api');
    if (!api) return;

    const pickers = {
      il: root.querySelector('.loc-picker[data-location="il"]'),
      ilce: root.querySelector('.loc-picker[data-location="ilce"]'),
      mahalle: root.querySelector('.loc-picker[data-location="mahalle"]'),
    };
    if (!pickers.il || !pickers.ilce || !pickers.mahalle) return;

    const fetchList = async (tip, params = {}) => {
      const url = new URL(api, window.location.origin);
      url.searchParams.set('tip', tip);
      Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));
      const res = await fetch(url.toString(), { headers: { Accept: 'application/json' } });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Lokasyon yüklenemedi');
      return json.data || [];
    };

    const closeAll = (except = null) => {
      Object.values(pickers).forEach((picker) => {
        if (!picker || picker === except) return;
        picker.classList.remove('is-open');
        const panel = picker.querySelector('.loc-picker__panel');
        const trigger = picker.querySelector('.loc-picker__trigger');
        if (panel) panel.hidden = true;
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      });
      const anyOpen = Object.values(pickers).some((p) => p && p.classList.contains('is-open'));
      document.body.classList.toggle('loc-picker-open', anyOpen);
    };

    const setDisabled = (picker, disabled) => {
      picker.classList.toggle('is-disabled', disabled);
      if (disabled) picker.setAttribute('data-disabled', '1');
      else picker.removeAttribute('data-disabled');
      const trigger = picker.querySelector('.loc-picker__trigger');
      const hidden = picker.querySelector('input[type="hidden"]');
      if (trigger) trigger.disabled = disabled;
      if (hidden) hidden.disabled = disabled;
      if (disabled) {
        picker.classList.remove('is-open');
        const panel = picker.querySelector('.loc-picker__panel');
        if (panel) panel.hidden = true;
      }
    };

    const setValue = (picker, value) => {
      const hidden = picker.querySelector('input[type="hidden"]');
      const valueEl = picker.querySelector('.loc-picker__value');
      const placeholder = picker.getAttribute('data-placeholder') || 'Seçin';
      if (hidden) hidden.value = value || '';
      if (valueEl) valueEl.textContent = value || placeholder;
      picker.classList.toggle('has-value', Boolean(value));
      picker.querySelectorAll('.loc-picker__option').forEach((opt) => {
        const active = opt.getAttribute('data-value') === value;
        opt.classList.toggle('is-active', active);
        opt.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    };

    const fillOptions = (picker, items, emptyText = 'Sonuç yok') => {
      const list = picker.querySelector('.loc-picker__list');
      if (!list) return;
      const current = picker.querySelector('input[type="hidden"]')?.value || '';
      list.innerHTML = '';
      if (!items.length) {
        const li = document.createElement('li');
        li.className = 'loc-picker__empty';
        li.textContent = emptyText;
        list.appendChild(li);
        return;
      }
      items.forEach((item) => {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'loc-picker__option' + (item === current ? ' is-active' : '');
        btn.setAttribute('role', 'option');
        btn.setAttribute('data-value', item);
        btn.setAttribute('aria-selected', item === current ? 'true' : 'false');
        btn.textContent = item;
        li.appendChild(btn);
        list.appendChild(li);
      });
    };

    const openPicker = (picker) => {
      if (picker.classList.contains('is-disabled')) return;
      closeAll(picker);
      const panel = picker.querySelector('.loc-picker__panel');
      const trigger = picker.querySelector('.loc-picker__trigger');
      const search = picker.querySelector('.loc-picker__search');
      picker.classList.add('is-open');
      if (panel) panel.hidden = false;
      if (trigger) trigger.setAttribute('aria-expanded', 'true');
      document.body.classList.add('loc-picker-open');
      if (search) {
        search.value = '';
        filterOptions(picker, '');
        setTimeout(() => search.focus(), 10);
      }
    };

    const filterOptions = (picker, query) => {
      const q = query.trim().toLocaleLowerCase('tr');
      let visible = 0;
      picker.querySelectorAll('.loc-picker__option').forEach((opt) => {
        const show = !q || opt.textContent.toLocaleLowerCase('tr').includes(q);
        opt.parentElement.style.display = show ? '' : 'none';
        if (show) visible += 1;
      });
      let noResult = picker.querySelector('.loc-picker__noresult');
      if (!visible && picker.querySelectorAll('.loc-picker__option').length) {
        if (!noResult) {
          noResult = document.createElement('li');
          noResult.className = 'loc-picker__noresult';
          noResult.textContent = 'Eşleşen sonuç yok';
          picker.querySelector('.loc-picker__list')?.appendChild(noResult);
        }
        noResult.hidden = false;
      } else if (noResult) {
        noResult.hidden = true;
      }
    };

    Object.values(pickers).forEach((picker) => {
      const trigger = picker.querySelector('.loc-picker__trigger');
      const search = picker.querySelector('.loc-picker__search');

      trigger?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (picker.classList.contains('is-open')) {
          closeAll();
        } else {
          openPicker(picker);
        }
      });

      search?.addEventListener('input', () => {
        filterOptions(picker, search.value);
      });

      picker.addEventListener('click', async (e) => {
        const option = e.target.closest('.loc-picker__option');
        if (!option) return;
        e.stopPropagation();
        const value = option.getAttribute('data-value') || '';
        const type = picker.getAttribute('data-location');
        setValue(picker, value);
        closeAll();

        if (type === 'il') {
          setValue(pickers.ilce, '');
          setValue(pickers.mahalle, '');
          setDisabled(pickers.ilce, true);
          setDisabled(pickers.mahalle, true);
          fillOptions(pickers.ilce, [], 'İlçe seçin');
          fillOptions(pickers.mahalle, [], 'Mahalle seçin');
          if (!value) return;
          try {
            const items = await fetchList('ilceler', { il: value });
            fillOptions(pickers.ilce, items, 'İlçe bulunamadı');
            setDisabled(pickers.ilce, false);
          } catch (err) {
            console.error(err);
          }
        }

        if (type === 'ilce') {
          setValue(pickers.mahalle, '');
          setDisabled(pickers.mahalle, true);
          fillOptions(pickers.mahalle, [], 'Mahalle seçin');
          const ilVal = pickers.il.querySelector('input[type="hidden"]')?.value || '';
          if (!value || !ilVal) return;
          try {
            const items = await fetchList('mahalleler', { il: ilVal, ilce: value });
            fillOptions(pickers.mahalle, items, 'Mahalle bulunamadı');
            setDisabled(pickers.mahalle, false);
          } catch (err) {
            console.error(err);
          }
        }
      });
    });
  };

  document.querySelectorAll('[data-lokasyon-api]').forEach(initLocationSelects);

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.loc-picker')) {
      document.querySelectorAll('.loc-picker.is-open').forEach((picker) => {
        picker.classList.remove('is-open');
        const panel = picker.querySelector('.loc-picker__panel');
        const trigger = picker.querySelector('.loc-picker__trigger');
        if (panel) panel.hidden = true;
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      });
      document.body.classList.remove('loc-picker-open');
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.loc-picker.is-open').forEach((picker) => {
      picker.classList.remove('is-open');
      const panel = picker.querySelector('.loc-picker__panel');
      const trigger = picker.querySelector('.loc-picker__trigger');
      if (panel) panel.hidden = true;
      if (trigger) trigger.setAttribute('aria-expanded', 'false');
    });
    document.body.classList.remove('loc-picker-open');
  });

  const catScroll = document.getElementById('catScroll');
  document.querySelectorAll('[data-cat-scroll]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!catScroll) return;
      const dir = Number(btn.getAttribute('data-cat-scroll') || 1);
      catScroll.scrollBy({ left: dir * 280, behavior: 'smooth' });
    });
  });

  const catSearch = document.getElementById('filterCatSearch');
  const catList = document.getElementById('filterCatList');
  if (catSearch && catList) {
    catSearch.addEventListener('input', () => {
      const q = catSearch.value.trim().toLocaleLowerCase('tr');
      catList.querySelectorAll('[data-cat-name]').forEach((row) => {
        const name = row.getAttribute('data-cat-name') || '';
        row.style.display = !q || name.includes(q) ? '' : 'none';
      });
    });
  }

  const profileBtn = document.getElementById('profileMenuBtn');
  const profileDropdown = document.getElementById('profileMenuDropdown');
  if (profileBtn && profileDropdown) {
    profileBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = profileDropdown.hidden;
      profileDropdown.hidden = !open;
      profileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', (e) => {
      if (!e.target.closest('.profile-menu')) {
        profileDropdown.hidden = true;
        profileBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  const showToast = (message) => {
    document.querySelectorAll('.site-toast').forEach((el) => el.remove());
    const toast = document.createElement('div');
    toast.className = 'site-toast';
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    document.body.appendChild(toast);
    window.setTimeout(() => {
      toast.classList.add('is-leaving');
      window.setTimeout(() => toast.remove(), 180);
    }, 2200);
  };

  const cartIconSvg =
    '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h2.2l1.3 10.2a2 2 0 0 0 2 1.8h7.8a2 2 0 0 0 2-1.7L21 8H7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.3" fill="currentColor"/><circle cx="17" cy="20" r="1.3" fill="currentColor"/></svg>';

  const syncHeaderCart = (count) => {
    const n = Number(count) || 0;
    const nav = document.querySelector('.nav');
    if (!nav) return;
    let cartBtn = nav.querySelector('.cart-btn');
    if (!cartBtn) return;

    if (n <= 0) {
      if (cartBtn.tagName === 'A') {
        const url = cartBtn.getAttribute('href') || '';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'cart-btn';
        btn.setAttribute('data-empty-guard', '');
        btn.setAttribute('data-empty-message', 'Sepetiniz boştur.');
        if (url) btn.setAttribute('data-cart-url', url);
        btn.setAttribute('aria-label', 'Sepet');
        btn.innerHTML = cartIconSvg;
        cartBtn.replaceWith(btn);
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          showToast('Sepetiniz boştur.');
        });
      } else {
        const badge = cartBtn.querySelector('.cart-btn__count');
        if (badge) badge.remove();
      }
      return;
    }

    if (cartBtn.tagName === 'BUTTON') {
      const url = cartBtn.getAttribute('data-cart-url') || cartBtn.getAttribute('href') || '';
      const link = document.createElement('a');
      link.className = 'cart-btn';
      link.href = url || '#';
      link.setAttribute('aria-label', 'Sepet');
      link.setAttribute('data-cart-link', '');
      link.innerHTML = cartIconSvg + `<span class="cart-btn__count">${n}</span>`;
      cartBtn.replaceWith(link);
      cartBtn = link;
    } else {
      let badge = cartBtn.querySelector('.cart-btn__count');
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'cart-btn__count';
        cartBtn.appendChild(badge);
      }
      badge.textContent = String(n);
    }

    const profileSepet = document.querySelector('.profile-menu__dropdown [data-empty-message="Sepetiniz boştur."]');
    if (profileSepet && profileSepet.tagName === 'BUTTON') {
      const a = document.createElement('a');
      a.href = cartBtn.getAttribute('href') || '#';
      a.textContent = 'Sepetim';
      profileSepet.replaceWith(a);
    }
  };

  document.querySelectorAll('form.menu-item__add').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      const submitBtn = form.querySelector('[type="submit"]');
      if (submitBtn && submitBtn.hasAttribute('data-require-auth')) {
        return;
      }
      e.preventDefault();
      if (form.dataset.busy === '1') return;
      form.dataset.busy = '1';
      if (submitBtn) submitBtn.disabled = true;
      try {
        const res = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (!data) {
          showToast('Sepete eklenemedi.');
          return;
        }
        if (!data.ok) {
          showToast(data.message || 'Sepete eklenemedi.');
          if (data.redirect) {
            window.setTimeout(() => {
              window.location.href = data.redirect;
            }, 900);
          }
          return;
        }
        syncHeaderCart(data.cart_count);
        showToast(data.message || 'Sepete eklendi.');
      } catch (err) {
        showToast('Bağlantı hatası. Tekrar dene.');
      } finally {
        form.dataset.busy = '0';
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  });

  document.querySelectorAll('[data-empty-guard]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      const message = el.getAttribute('data-empty-message') || 'Kayıt bulunamadı.';
      showToast(message);
      if (profileDropdown) {
        profileDropdown.hidden = true;
        profileBtn?.setAttribute('aria-expanded', 'false');
      }
    });
  });

  const settingsModal = document.getElementById('settingsModal');
  const syncSettingsReturnTo = () => {
    if (!settingsModal) return;
    const path = window.location.pathname + window.location.search;
    const base = settingsModal.getAttribute('data-base-url') || '';
    const relative = base && path.startsWith(base) ? (path.slice(base.length) || '/') : path;
    settingsModal.querySelectorAll('.settings-return-to').forEach((input) => {
      input.value = relative;
    });
  };

  const switchSettingsTab = (tabName) => {
    if (!settingsModal || !tabName) return;
    settingsModal.querySelectorAll('[data-settings-tab-btn]').forEach((btn) => {
      const active = btn.getAttribute('data-settings-tab-btn') === tabName;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    settingsModal.querySelectorAll('[data-settings-panel]').forEach((panel) => {
      panel.hidden = panel.getAttribute('data-settings-panel') !== tabName;
    });
    settingsModal.setAttribute('data-active-tab', tabName);
  };

  const openSettingsModal = (tabName) => {
    if (!settingsModal) return;
    syncSettingsReturnTo();
    const tab = tabName || settingsModal.getAttribute('data-active-tab') || 'profil';
    switchSettingsTab(tab);
    settingsModal.hidden = false;
    settingsModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('auth-modal-open');
    if (profileDropdown) {
      profileDropdown.hidden = true;
      profileBtn?.setAttribute('aria-expanded', 'false');
    }
    const first = document.getElementById('settings_ad');
    if (first && tab === 'profil') setTimeout(() => first.focus(), 30);
  };
  const closeSettingsModal = () => {
    if (!settingsModal) return;
    settingsModal.hidden = true;
    settingsModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('auth-modal-open');
  };

  document.querySelectorAll('[data-settings-open]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      openSettingsModal(el.getAttribute('data-settings-tab') || 'profil');
    });
  });

  if (settingsModal) {
    settingsModal.querySelectorAll('[data-settings-close]').forEach((el) => {
      el.addEventListener('click', closeSettingsModal);
    });
    settingsModal.querySelectorAll('[data-settings-tab-btn]').forEach((btn) => {
      btn.addEventListener('click', () => {
        switchSettingsTab(btn.getAttribute('data-settings-tab-btn') || 'profil');
      });
    });
    syncSettingsReturnTo();
  }

  // settings=1 query ile aç
  const bootParams = new URLSearchParams(window.location.search);
  if (bootParams.get('settings') === '1') {
    openSettingsModal(bootParams.get('settings_tab') || 'profil');
    bootParams.delete('settings');
    bootParams.delete('settings_tab');
    const cleanBoot = window.location.pathname + (bootParams.toString() ? '?' + bootParams.toString() : '');
    window.history.replaceState({}, '', cleanBoot);
  }

  // Sepet: +/- adet + adımlı checkout
  const checkoutWizard = document.getElementById('checkoutWizard');
  if (checkoutWizard) {
    const formatMoney = (n) =>
      Number(n).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';

    const csrf = checkoutWizard.getAttribute('data-csrf') || '';
    const updateUrl = checkoutWizard.getAttribute('data-update-url') || window.location.pathname;

    const updateTotals = (data) => {
      const ara = checkoutWizard.querySelector('[data-cart-ara]');
      const indirim = checkoutWizard.querySelector('[data-cart-indirim]');
      const kampanya = checkoutWizard.querySelector('[data-cart-kampanya]');
      const kampanyaTutar = Number(data.kampanya_indirim || 0);
      if (ara) ara.textContent = formatMoney(kampanyaTutar > 0 ? (data.liste_toplam || 0) : (data.ara_toplam || 0));
      if (kampanya) kampanya.textContent = '-' + formatMoney(kampanyaTutar);
      checkoutWizard.querySelectorAll('[data-cart-odenecek]').forEach((el) => {
        el.textContent = formatMoney(data.odenecek || 0);
      });
      if (indirim) indirim.textContent = '-' + formatMoney(data.indirim || 0);
      const badge = document.querySelector('.cart-btn__count');
      if (badge) {
        const count = Number(data.cart_count || 0);
        if (count > 0) badge.textContent = String(count);
        else badge.remove();
      }
    };

    const updateQty = async (line, nextAdet) => {
      const key = line.getAttribute('data-cart-key');
      if (!key) return;
      const input = line.querySelector('input[type="number"]');
      const totalEl = line.querySelector('[data-line-total]');
      const unit = parseFloat(line.getAttribute('data-unit-price') || '0') || 0;
      if (input) input.value = String(nextAdet);
      if (totalEl) totalEl.textContent = formatMoney(unit * nextAdet);

      const body = new URLSearchParams();
      body.set('csrf_token', csrf);
      body.set('action', 'guncelle');
      body.set('cart_key', key);
      body.set('adet', String(nextAdet));
      body.set('ajax', '1');

      try {
        const res = await fetch(updateUrl, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (!data.ok) return;
        if (data.empty) {
          window.location.reload();
          return;
        }
        if (input) input.value = String(data.adet);
        if (totalEl) totalEl.textContent = formatMoney(data.line_total);
        updateTotals(data);
      } catch (err) {
        window.location.reload();
      }
    };

    checkoutWizard.querySelectorAll('[data-cart-qty]').forEach((stepper) => {
      const line = stepper.closest('.cart-line');
      const input = stepper.querySelector('input[type="number"]');
      if (!line || !input) return;
      stepper.querySelectorAll('[data-qty]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const delta = parseInt(btn.getAttribute('data-qty') || '0', 10) || 0;
          const max = parseInt(input.getAttribute('max') || '99', 10) || 99;
          const current = parseInt(input.value || '1', 10) || 1;
          const next = Math.min(max, Math.max(1, current + delta));
          if (next === current) return;
          updateQty(line, next);
        });
      });
    });

    let currentStep = 1;
    const panels = checkoutWizard.querySelectorAll('[data-checkout-step]');
    const tabs = checkoutWizard.querySelectorAll('[data-step-tab]');

    const setStep = (step) => {
      currentStep = step;
      panels.forEach((panel) => {
        const n = Number(panel.getAttribute('data-checkout-step') || 0);
        panel.hidden = n !== step;
      });
      tabs.forEach((tab) => {
        const n = Number(tab.getAttribute('data-step-tab') || 0);
        tab.classList.toggle('is-active', n === step);
        tab.classList.toggle('is-done', n < step);
        if (n <= step) tab.disabled = false;
      });
      checkoutWizard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const validateAddressStep = () => {
      const form = document.getElementById('siparisForm');
      if (!form) return true;
      const checked = form.querySelector('input[name="adres_modu"]:checked');
      const mode = checked ? checked.value : (form.querySelector('input[name="adres_modu"][type="hidden"]')?.value || 'yeni');
      if (mode !== 'yeni') return true;
      const il = form.querySelector('.loc-picker[data-location="il"] input[type="hidden"]');
      const ilce = form.querySelector('.loc-picker[data-location="ilce"] input[type="hidden"]');
      const mahalle = form.querySelector('.loc-picker[data-location="mahalle"] input[type="hidden"]');
      const detay = document.getElementById('adres_detay');
      if (!il?.value || !ilce?.value || !mahalle?.value) {
        window.alert('İl, ilçe ve mahalle seçmelisin.');
        return false;
      }
      if (detay && !detay.value.trim()) {
        window.alert('Adres detayını yazmalısın.');
        detay.focus();
        return false;
      }
      const kaydet = document.getElementById('adresKaydetCheck');
      const takma = document.getElementById('adres_takma_checkout');
      if (kaydet && kaydet.checked && takma && !takma.value.trim()) {
        window.alert('Adresi kaydetmek için takma ad yazmalısın.');
        takma.focus();
        return false;
      }
      return true;
    };

    checkoutWizard.querySelectorAll('[data-step-next]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const next = Number(btn.getAttribute('data-step-next') || 0);
        if (next === 3 && !validateAddressStep()) return;
        if (next >= 1 && next <= 3) setStep(next);
      });
    });
    checkoutWizard.querySelectorAll('[data-step-prev]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const prev = Number(btn.getAttribute('data-step-prev') || 0);
        if (prev >= 1 && prev <= 3) setStep(prev);
      });
    });
    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const n = Number(tab.getAttribute('data-step-tab') || 0);
        if (tab.disabled || n < 1) return;
        if (n > currentStep) return;
        setStep(n);
      });
    });
  }

  // Checkout: kayıtlı / yeni adres & kart
  const siparisForm = document.getElementById('siparisForm');
  if (siparisForm) {
    siparisForm.setAttribute('novalidate', 'novalidate');
    const yeniAdresBlock = document.getElementById('yeniAdresBlock');
    const krediKartSection = document.getElementById('krediKartSection');
    const yeniKartBlock = document.getElementById('yeniKartBlock');
    const adresIdInput = document.getElementById('adresIdInput');
    const kartIdInput = document.getElementById('kartIdInput');

    const setRequired = (el, on) => {
      if (!el) return;
      if (on) el.setAttribute('required', 'required');
      else el.removeAttribute('required');
    };

    const syncTakmaAd = () => {
      const kaydet = document.getElementById('adresKaydetCheck');
      const wrap = document.getElementById('adresTakmaWrap');
      const takma = document.getElementById('adres_takma_checkout');
      const on = Boolean(kaydet && kaydet.checked);
      if (wrap) wrap.hidden = !on;
      setRequired(takma, on);
      if (!on && takma) takma.value = '';
    };

    const syncAdresMode = () => {
      const checked = siparisForm.querySelector('input[name="adres_modu"]:checked');
      const hiddenMode = siparisForm.querySelector('input[name="adres_modu"][type="hidden"]');
      let isYeni = false;
      if (checked) {
        isYeni = checked.value === 'yeni';
      } else if (hiddenMode) {
        isYeni = hiddenMode.value === 'yeni';
      }
      if (yeniAdresBlock) {
        yeniAdresBlock.hidden = !isYeni;
      }
      if (adresIdInput && checked && checked.value === 'kayitli') {
        adresIdInput.value = checked.getAttribute('data-adres-id') || '';
      }
      ['il', 'ilce', 'mahalle'].forEach((name) => {
        const input = siparisForm.querySelector(`.loc-picker[data-location="${name}"] input[type="hidden"]`);
        setRequired(input, isYeni);
      });
      setRequired(document.getElementById('adres_detay'), isYeni);
      if (isYeni) {
        syncTakmaAd();
      } else {
        const wrap = document.getElementById('adresTakmaWrap');
        const takma = document.getElementById('adres_takma_checkout');
        const kaydet = document.getElementById('adresKaydetCheck');
        if (wrap) wrap.hidden = true;
        if (takma) {
          takma.value = '';
          setRequired(takma, false);
        }
        if (kaydet) kaydet.checked = false;
      }
    };

    const syncKartTakma = () => {
      const kaydet = document.getElementById('kartKaydetCheck');
      const wrap = document.getElementById('kartTakmaWrap');
      const takma = document.getElementById('kart_takma');
      const on = Boolean(kaydet && kaydet.checked);
      if (wrap) wrap.hidden = !on;
      setRequired(takma, on);
      if (!on && takma) takma.value = '';
    };

    const clearKartRequired = () => {
      ['kart_sahibi', 'kart_no', 'kart_skt', 'kart_cvv', 'kart_takma'].forEach((id) => {
        setRequired(document.getElementById(id), false);
      });
      const wrap = document.getElementById('kartTakmaWrap');
      const kaydet = document.getElementById('kartKaydetCheck');
      if (wrap) wrap.hidden = true;
      if (kaydet) kaydet.checked = false;
    };

    const syncKartFormMode = () => {
      const yontem = siparisForm.querySelector('input[name="odeme_yontemi"]:checked')?.value || 'nakit';
      const isKredi = yontem === 'kredi_karti';
      if (krediKartSection) krediKartSection.hidden = !isKredi;
      if (!isKredi) {
        if (yeniKartBlock) yeniKartBlock.hidden = true;
        clearKartRequired();
        return;
      }

      const checked = siparisForm.querySelector('input[name="odeme_modu"]:checked');
      const hiddenMode = siparisForm.querySelector('input[name="odeme_modu"][type="hidden"]');
      let isYeni = false;
      if (checked) {
        isYeni = checked.value === 'yeni';
      } else if (hiddenMode) {
        isYeni = hiddenMode.value === 'yeni';
      } else {
        isYeni = true;
      }
      if (yeniKartBlock) yeniKartBlock.hidden = !isYeni;
      if (kartIdInput && checked && checked.value === 'kayitli') {
        kartIdInput.value = checked.getAttribute('data-kart-id') || '';
      }
      ['kart_sahibi', 'kart_no', 'kart_skt', 'kart_cvv'].forEach((id) => {
        setRequired(document.getElementById(id), isYeni);
      });
      if (isYeni) syncKartTakma();
      else clearKartRequired();
    };

    siparisForm.querySelectorAll('input[name="adres_modu"]').forEach((el) => {
      el.addEventListener('change', syncAdresMode);
    });
    const adresKaydetCheck = document.getElementById('adresKaydetCheck');
    if (adresKaydetCheck) {
      adresKaydetCheck.addEventListener('change', syncTakmaAd);
    }
    siparisForm.querySelectorAll('input[name="odeme_yontemi"]').forEach((el) => {
      el.addEventListener('change', syncKartFormMode);
    });
    siparisForm.querySelectorAll('input[name="odeme_modu"]').forEach((el) => {
      el.addEventListener('change', syncKartFormMode);
    });
    const kartKaydetCheck = document.getElementById('kartKaydetCheck');
    if (kartKaydetCheck) {
      kartKaydetCheck.addEventListener('change', syncKartTakma);
    }
    syncAdresMode();
    syncTakmaAd();
    syncKartFormMode();

    // Canlı kart önizleme
    const ccName = document.querySelector('[data-cc-name]');
    const ccNumber = document.querySelector('[data-cc-number]');
    const ccExp = document.querySelector('[data-cc-exp]');
    const ccCvv = document.querySelector('[data-cc-cvv]');
    const ccBrand = document.querySelector('[data-cc-brand]');
    const kartSahibi = document.getElementById('kart_sahibi');
    const kartNo = document.getElementById('kart_no');
    const kartSkt = document.getElementById('kart_skt');
    const kartCvv = document.getElementById('kart_cvv');

    const detectBrand = (digits) => {
      if (/^4/.test(digits)) return 'VISA';
      if (/^5[1-5]/.test(digits) || /^2(2|7)/.test(digits)) return 'MASTERCARD';
      if (/^3[47]/.test(digits)) return 'AMEX';
      if (/^9/.test(digits)) return 'TROY';
      return 'KART';
    };

    const formatCardGroups = (digits) => {
      const parts = [];
      for (let i = 0; i < 16; i += 1) {
        parts.push(digits[i] || '•');
      }
      return [
        parts.slice(0, 4).join(''),
        parts.slice(4, 8).join(''),
        parts.slice(8, 12).join(''),
        parts.slice(12, 16).join(''),
      ].join(' ');
    };

    const formatExpiry = (digits) => {
      const d = digits.slice(0, 4);
      if (d.length <= 2) return d;
      return d.slice(0, 2) + '/' + d.slice(2);
    };

    const syncCardPreview = () => {
      const name = (kartSahibi?.value || '').trim();
      if (ccName) ccName.textContent = name || 'AD SOYAD';

      if (kartNo) {
        const raw = kartNo.value;
        const digits = raw.replace(/\D/g, '').slice(0, 16);
        const grouped = digits.replace(/(\d{4})(?=\d)/g, '$1 ').trim();
        if (raw !== grouped) {
          const prev = kartNo.selectionStart ?? grouped.length;
          const digitsBefore = raw.slice(0, prev).replace(/\D/g, '').length;
          kartNo.value = grouped;
          let caret = 0;
          let seen = 0;
          while (caret < grouped.length && seen < digitsBefore) {
            if (/\d/.test(grouped[caret])) seen += 1;
            caret += 1;
          }
          try {
            kartNo.setSelectionRange(caret, caret);
          } catch (err) {}
        }
        if (ccNumber) ccNumber.textContent = formatCardGroups(digits);
        if (ccBrand) ccBrand.textContent = detectBrand(digits);
      }

      if (kartSkt) {
        const raw = kartSkt.value;
        const digits = raw.replace(/\D/g, '').slice(0, 4);
        const formatted = formatExpiry(digits);
        if (raw !== formatted) {
          const prev = kartSkt.selectionStart ?? formatted.length;
          const digitsBefore = raw.slice(0, prev).replace(/\D/g, '').length;
          kartSkt.value = formatted;
          let caret = 0;
          let seen = 0;
          while (caret < formatted.length && seen < digitsBefore) {
            if (/\d/.test(formatted[caret])) seen += 1;
            caret += 1;
          }
          try {
            kartSkt.setSelectionRange(caret, caret);
          } catch (err) {}
        }
        if (ccExp) {
          if (!digits) ccExp.textContent = 'AA/YY';
          else {
            const ay = digits.slice(0, 2).padEnd(2, '•');
            const yy = digits.length > 2 ? digits.slice(2).padEnd(2, '•') : '••';
            ccExp.textContent = `${ay}/${yy}`;
          }
        }
      }

      const cvv = (kartCvv?.value || '').replace(/\D/g, '').slice(0, 3);
      if (kartCvv && kartCvv.value !== cvv) kartCvv.value = cvv;
      if (ccCvv) ccCvv.textContent = cvv ? '•'.repeat(cvv.length) : '•••';
    };

    [kartSahibi, kartNo, kartSkt, kartCvv].forEach((el) => {
      if (!el) return;
      el.addEventListener('input', syncCardPreview);
      el.addEventListener('blur', syncCardPreview);
    });
    syncCardPreview();

    siparisForm.addEventListener('submit', (e) => {
      const yontem = siparisForm.querySelector('input[name="odeme_yontemi"]:checked')?.value || 'nakit';
      if (yontem !== 'kredi_karti') return;

      const checked = siparisForm.querySelector('input[name="odeme_modu"]:checked');
      const hiddenMode = siparisForm.querySelector('input[name="odeme_modu"][type="hidden"]');
      let isYeni = false;
      if (checked) isYeni = checked.value === 'yeni';
      else if (hiddenMode) isYeni = hiddenMode.value === 'yeni';
      else isYeni = true;
      if (!isYeni) return;

      const fields = ['kart_sahibi', 'kart_no', 'kart_skt', 'kart_cvv'];
      for (const id of fields) {
        const el = document.getElementById(id);
        if (el && !String(el.value || '').trim()) {
          e.preventDefault();
          window.alert('Ödeme bilgilerini eksiksiz doldurmalısın.');
          el.focus();
          return;
        }
      }
      const sktDigits = (kartSkt?.value || '').replace(/\D/g, '');
      if (sktDigits.length !== 4) {
        e.preventDefault();
        window.alert('Son kullanma AA/YY formatında olmalı. Örn. 12/27');
        kartSkt?.focus();
        return;
      }
      const cvvDigits = (kartCvv?.value || '').replace(/\D/g, '');
      if (cvvDigits.length !== 3) {
        e.preventDefault();
        window.alert('CVV 3 haneli olmalı.');
        kartCvv?.focus();
        return;
      }
      const kaydet = document.getElementById('kartKaydetCheck');
      const takma = document.getElementById('kart_takma');
      if (kaydet && kaydet.checked && takma && !takma.value.trim()) {
        e.preventDefault();
        window.alert('Kartı kaydetmek için takma ad yazmalısın.');
        takma.focus();
      }
    });
  }

  // Ürün detay: seçenek fiyatı + adet
  const productForm = document.getElementById('productCustomizeForm');
  if (productForm) {
    const baseEl = document.getElementById('productBasePrice');
    const totalEl = document.getElementById('productTotalPrice');
    const adetEl = document.getElementById('urunAdet');
    const base = parseFloat(baseEl?.getAttribute('data-base') || '0') || 0;

    const formatMoney = (n) =>
      n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';

    const recalc = () => {
      let extra = 0;
      productForm.querySelectorAll('input[data-price]:checked').forEach((input) => {
        extra += parseFloat(input.getAttribute('data-price') || '0') || 0;
      });
      const adet = Math.max(1, parseInt(adetEl?.value || '1', 10) || 1);
      if (totalEl) totalEl.textContent = formatMoney((base + extra) * adet);
    };

    productForm.querySelectorAll('input[data-price]').forEach((input) => {
      input.addEventListener('change', recalc);
    });

    productForm.querySelectorAll('[data-qty]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (!adetEl) return;
        const delta = parseInt(btn.getAttribute('data-qty') || '0', 10) || 0;
        const max = parseInt(adetEl.getAttribute('max') || '99', 10) || 99;
        const next = Math.min(max, Math.max(1, (parseInt(adetEl.value || '1', 10) || 1) + delta));
        adetEl.value = String(next);
        recalc();
      });
    });

    recalc();
  }

  const modal = document.getElementById('authModal');
  let openAuthModal = null;

  if (modal) {
  const messageEl = document.getElementById('authModalMessage');
  const defaultMessage = messageEl ? messageEl.textContent : '';

  const switchAuthPanel = (panelName) => {
    modal.querySelectorAll('[data-auth-panel]').forEach((panel) => {
      panel.hidden = panel.getAttribute('data-auth-panel') !== panelName;
    });
  };

  openAuthModal = (options = {}) => {
    const panel = options.panel || 'login';
    const message = options.message || '';
    switchAuthPanel(panel);
    if (panel === 'login' && messageEl) {
      messageEl.textContent = message || defaultMessage;
    }
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('auth-modal-open');
    const focusId = panel === 'register' ? 'reg_ad' : (panel === 'verify' ? 'modal_otp' : 'modal_email');
    const focusEl = document.getElementById(focusId);
    if (focusEl) {
      setTimeout(() => focusEl.focus(), 30);
    }
  };

  const closeAuthModal = () => {
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('auth-modal-open');
  };

  const isValidEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
  const normalizePhone = (value) => {
    let digits = String(value).replace(/\D+/g, '');
    if (digits.startsWith('90') && digits.length === 12) digits = '0' + digits.slice(2);
    if (digits.length === 10 && digits.startsWith('5')) digits = '0' + digits;
    return digits;
  };
  const isValidPhone = (value) => /^05\d{9}$/.test(normalizePhone(value));

  const markField = (input, message) => {
    const field = input ? (input.closest('.auth-field') || input.closest('.form-group')) : null;
    const errorEl = field ? field.querySelector('[data-field-error]') : null;
    if (!input) return;
    if (field) {
      if (message) field.classList.add('is-invalid');
      else field.classList.remove('is-invalid');
    }
    if (errorEl) {
      if (message) {
        errorEl.hidden = false;
        errorEl.textContent = message;
      } else {
        errorEl.hidden = true;
        errorEl.textContent = '';
      }
    } else if (message && !field) {
      input.setCustomValidity(message);
    } else if (!message) {
      input.setCustomValidity('');
    }
  };

  const emailErrorMessage = (email) => {
    if (!email) return 'E-posta gerekli.';
    if (!email.includes('@')) return 'E-posta adresinde @ işareti olmalı.';
    if (!isValidEmail(email)) return 'Geçerli bir e-posta adresi yaz (ornek@mail.com).';
    return '';
  };

  const phoneErrorMessage = (phone) => {
    if (!phone) return 'Telefon numarası gerekli.';
    const digits = normalizePhone(phone);
    if (digits.length !== 11) return 'Telefon 11 rakam olmalı (05xxxxxxxxx).';
    if (!isValidPhone(phone)) return 'Telefon 05 ile başlamalı ve 11 rakam olmalı.';
    return '';
  };

  const validateAccountFields = (form) => {
    const emailInput = form.querySelector('[name="email"]');
    const phoneInput = form.querySelector('[name="telefon"]');
    if (!emailInput && !phoneInput) return true;

    let ok = true;
    let focusEl = null;
    if (emailInput) {
      const message = emailErrorMessage(emailInput.value.trim());
      markField(emailInput, message);
      if (message) {
        ok = false;
        focusEl = focusEl || emailInput;
      }
    }
    if (phoneInput) {
      const message = phoneErrorMessage(phoneInput.value.trim());
      markField(phoneInput, message);
      if (message) {
        ok = false;
        focusEl = focusEl || phoneInput;
      }
    }
    if (focusEl) focusEl.focus();
    return ok;
  };

  const bindAccountFormValidation = (form) => {
    if (!form || form.dataset.accountValidateBound === '1') return;
    form.dataset.accountValidateBound = '1';

    form.querySelectorAll('input[type="tel"][name="telefon"]').forEach((input) => {
      input.setAttribute('maxlength', '11');
      input.setAttribute('inputmode', 'numeric');
      input.addEventListener('input', () => {
        const digits = input.value.replace(/\D+/g, '').slice(0, 11);
        if (digits !== input.value) input.value = digits;
        markField(input, '');
      });
      input.addEventListener('blur', () => {
        markField(input, phoneErrorMessage(input.value.trim()));
      });
    });

    const emailInput = form.querySelector('[name="email"]');
    if (emailInput) {
      emailInput.addEventListener('input', () => markField(emailInput, ''));
      emailInput.addEventListener('blur', () => {
        markField(emailInput, emailErrorMessage(emailInput.value.trim()));
      });
    }

    form.addEventListener('submit', (e) => {
      if (!validateAccountFields(form)) {
        e.preventDefault();
        return;
      }
      const phoneInput = form.querySelector('[name="telefon"]');
      if (phoneInput) {
        phoneInput.value = normalizePhone(phoneInput.value);
      }
      if (form.getAttribute('data-auth-form') === 'register') {
        const sifre = form.querySelector('#reg_sifre');
        const sifre2 = form.querySelector('#reg_sifre2');
        if (sifre && sifre2 && sifre.value !== sifre2.value) {
          e.preventDefault();
          alert('Şifreler eşleşmiyor.');
          sifre2.focus();
        }
      }
    });
  };

  modal.querySelectorAll('[data-auth-form]').forEach(bindAccountFormValidation);
  document.querySelectorAll('form[data-account-validate]').forEach(bindAccountFormValidation);

  modal.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-toggle-password');
      const input = id ? document.getElementById(id) : null;
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Gizle' : 'Göster';
    });
  });

  document.querySelectorAll('[data-auth-open]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      openAuthModal({ panel: el.getAttribute('data-auth-open') || 'login' });
    });
  });

  document.querySelectorAll('[data-require-auth]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      const message = el.getAttribute('data-auth-message') || defaultMessage;
      openAuthModal({ panel: 'login', message });
    });
  });

  modal.querySelectorAll('[data-auth-switch]').forEach((el) => {
    el.addEventListener('click', () => {
      switchAuthPanel(el.getAttribute('data-auth-switch') || 'login');
    });
  });

  modal.querySelectorAll('[data-auth-close]').forEach((el) => {
    el.addEventListener('click', closeAuthModal);
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !modal.hidden) {
      closeAuthModal();
    }
  });

  const params = new URLSearchParams(window.location.search);
  const authParam = params.get('auth');
  if (authParam === 'login' || authParam === 'register' || authParam === 'verify') {
    openAuthModal({ panel: authParam });
    params.delete('auth');
    const clean = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
    window.history.replaceState({}, '', clean);
  }
  } // end authModal

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && settingsModal && !settingsModal.hidden) {
      closeSettingsModal();
    }
  });

  /* —— Kampanya şeridi (yatay) —— */
  const campaignTrack = document.getElementById('campaignTrack');
  const campaignRail = document.getElementById('campaignRail');
  const campaignDots = document.getElementById('campaignDots');
  if (campaignTrack && campaignRail) {
    const slides = Array.from(campaignTrack.querySelectorAll('.campaign-card'));
    if (slides.length > 1) {
      let index = 0;
      let timer = null;
      const viewport = campaignRail.querySelector('.campaign-rail__viewport') || campaignRail;

      if (campaignDots) {
        campaignDots.hidden = false;
        slides.forEach((_, i) => {
          const dot = document.createElement('button');
          dot.type = 'button';
          dot.setAttribute('aria-label', 'Kampanya ' + (i + 1));
          if (i === 0) dot.classList.add('is-active');
          dot.addEventListener('click', () => goTo(i, true));
          campaignDots.appendChild(dot);
        });
      }

      const goTo = (i, pause) => {
        index = (i + slides.length) % slides.length;
        const w = viewport.clientWidth || campaignRail.clientWidth || 0;
        campaignTrack.style.transform = `translateX(-${index * w}px)`;
        if (campaignDots) {
          campaignDots.querySelectorAll('button').forEach((d, di) => {
            d.classList.toggle('is-active', di === index);
          });
        }
        if (pause) restart();
      };

      const next = () => goTo(index + 1, false);

      const restart = () => {
        if (timer) clearInterval(timer);
        timer = setInterval(next, 3200);
      };

      restart();
      campaignRail.addEventListener('mouseenter', () => {
        if (timer) clearInterval(timer);
      });
      campaignRail.addEventListener('mouseleave', restart);
      window.addEventListener('resize', () => goTo(index, false));
    }
  }

  /* —— İndirim çarkı —— */
  const wheelModal = document.getElementById('wheelModal');
  const wheelDisk = document.getElementById('wheelDisk');
  const wheelSpinBtn = document.getElementById('wheelSpinBtn');
  const wheelResult = document.getElementById('wheelResult');
  const wheelResultMsg = document.getElementById('wheelResultMsg');
  const wheelResultWin = document.getElementById('wheelResultWin');
  const wheelResultKod = document.getElementById('wheelResultKod');
  const wheelDetailLink = document.getElementById('wheelDetailLink');
  const wheelCopyKod = document.getElementById('wheelCopyKod');
  const confettiCanvas = document.getElementById('confettiCanvas');
  let wheelBusy = false;
  let wheelRotation = 0;
  let confettiAnim = null;

  const openWheelModal = () => {
    if (!wheelModal) return;
    wheelModal.hidden = false;
    document.body.style.overflow = 'hidden';
  };

  const closeWheelModal = () => {
    if (!wheelModal) return;
    wheelModal.hidden = true;
    document.body.style.overflow = '';
    stopConfetti();
  };

  document.querySelectorAll('[data-wheel-open]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      const loggedIn = wheelSpinBtn && wheelSpinBtn.dataset.loggedIn === '1';
      if (!loggedIn) {
        if (typeof openAuthModal === 'function' && openAuthModal) {
          openAuthModal({ panel: 'login' });
        } else {
          const url = new URL(window.location.href);
          url.searchParams.set('auth', 'login');
          window.location.href = url.toString();
        }
        return;
      }
      openWheelModal();
    });
  });

  if (wheelModal) {
    wheelModal.querySelectorAll('[data-wheel-close]').forEach((el) => {
      el.addEventListener('click', closeWheelModal);
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && wheelModal && !wheelModal.hidden) {
      closeWheelModal();
    }
  });

  const stopConfetti = () => {
    if (confettiAnim) {
      cancelAnimationFrame(confettiAnim);
      confettiAnim = null;
    }
    if (confettiCanvas) {
      const ctx = confettiCanvas.getContext('2d');
      if (ctx) ctx.clearRect(0, 0, confettiCanvas.width, confettiCanvas.height);
    }
  };

  const burstConfetti = () => {
    if (!confettiCanvas) return;
    const canvas = confettiCanvas;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const dpr = window.devicePixelRatio || 1;
    canvas.width = window.innerWidth * dpr;
    canvas.height = window.innerHeight * dpr;
    canvas.style.width = window.innerWidth + 'px';
    canvas.style.height = window.innerHeight + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const colors = ['#ff6a00', '#ff8c33', '#1a1a1a', '#ffffff', '#ffb347', '#ff4500'];
    const pieces = Array.from({ length: 140 }, () => ({
      x: Math.random() * window.innerWidth,
      y: -20 - Math.random() * window.innerHeight * 0.4,
      w: 6 + Math.random() * 8,
      h: 8 + Math.random() * 10,
      vx: -3 + Math.random() * 6,
      vy: 3 + Math.random() * 5,
      rot: Math.random() * Math.PI,
      vr: -0.2 + Math.random() * 0.4,
      color: colors[Math.floor(Math.random() * colors.length)],
    }));

    const start = performance.now();
    const tick = (now) => {
      const elapsed = now - start;
      ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);
      pieces.forEach((p) => {
        p.x += p.vx;
        p.y += p.vy;
        p.vy += 0.08;
        p.rot += p.vr;
        ctx.save();
        ctx.translate(p.x, p.y);
        ctx.rotate(p.rot);
        ctx.fillStyle = p.color;
        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
        ctx.restore();
      });
      if (elapsed < 3200) {
        confettiAnim = requestAnimationFrame(tick);
      } else {
        stopConfetti();
      }
    };
    confettiAnim = requestAnimationFrame(tick);
  };

  const spinWheelTo = (index, segments) =>
    new Promise((resolve) => {
      if (!wheelDisk) {
        resolve();
        return;
      }
      const segmentAngle = 360 / segments;
      const center = (index + 0.5) * segmentAngle;
      const extraTurns = 5 + Math.floor(Math.random() * 2);
      const target = extraTurns * 360 + (360 - center);
      wheelDisk.classList.remove('is-spinning');
      // force reflow
      void wheelDisk.offsetWidth;
      wheelDisk.classList.add('is-spinning');
      wheelRotation = target;
      wheelDisk.style.transform = `rotate(${wheelRotation}deg)`;
      const onEnd = () => {
        wheelDisk.removeEventListener('transitionend', onEnd);
        resolve();
      };
      wheelDisk.addEventListener('transitionend', onEnd);
      setTimeout(onEnd, 5000);
    });

  if (wheelSpinBtn) {
    wheelSpinBtn.addEventListener('click', async () => {
      if (wheelBusy) return;

      if (wheelSpinBtn.dataset.loggedIn !== '1') {
        closeWheelModal();
        if (typeof openAuthModal === 'function') {
          openAuthModal({ panel: 'login' });
        }
        return;
      }

      if (wheelSpinBtn.dataset.canSpin !== '1') {
        const kuponUrl = (wheelSpinBtn.dataset.kuponUrl || '').trim();
        if (kuponUrl) {
          window.location.href = kuponUrl;
          return;
        }
        if (wheelResult && wheelResultMsg) {
          wheelResult.hidden = false;
          wheelResultMsg.textContent = 'Bugün zaten çarkı çevirdin. Yarın tekrar dene.';
          if (wheelResultWin) wheelResultWin.hidden = true;
        }
        return;
      }

      wheelBusy = true;
      wheelSpinBtn.disabled = true;
      if (wheelResult) wheelResult.hidden = true;
      if (wheelResultWin) wheelResultWin.hidden = true;

      const form = new FormData();
      form.append('csrf_token', wheelSpinBtn.dataset.csrf || '');

      try {
        const res = await fetch(wheelSpinBtn.dataset.spinUrl || '', {
          method: 'POST',
          body: form,
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        });
        const data = await res.json();

        if (!data.ok) {
          if (data.auth && typeof openAuthModal === 'function') {
            closeWheelModal();
            openAuthModal({ panel: 'login' });
          } else if (wheelResult && wheelResultMsg) {
            wheelResult.hidden = false;
            wheelResultMsg.textContent = data.message || 'Bir hata oluştu.';
          }
          wheelSpinBtn.disabled = false;
          wheelBusy = false;
          return;
        }

        const segments = Number(wheelDisk?.dataset.segments || 8);
        await spinWheelTo(Number(data.index), segments);

        if (wheelResult && wheelResultMsg) {
          wheelResult.hidden = false;
          wheelResultMsg.textContent = data.message || '';
        }

        if (data.win) {
          burstConfetti();
          if (wheelResultWin) wheelResultWin.hidden = false;
          if (wheelResultKod) wheelResultKod.textContent = data.kod || '';
          if (wheelDetailLink) wheelDetailLink.href = data.detay_url || '#';
          wheelSpinBtn.textContent = 'Bugünkü kuponunu gör';
          wheelSpinBtn.dataset.canSpin = '0';
          if (data.detay_url) {
            wheelSpinBtn.dataset.kuponUrl = data.detay_url;
            wheelSpinBtn.disabled = false;
            wheelSpinBtn.classList.add('wheel-spin-btn--kupon');
          } else {
            wheelSpinBtn.disabled = true;
          }
        } else {
          if (wheelResultWin) wheelResultWin.hidden = true;
          wheelSpinBtn.textContent = 'Bugün çevirdin';
          wheelSpinBtn.dataset.canSpin = '0';
          wheelSpinBtn.dataset.kuponUrl = '';
          wheelSpinBtn.disabled = true;
        }
      } catch (err) {
        if (wheelResult && wheelResultMsg) {
          wheelResult.hidden = false;
          wheelResultMsg.textContent = 'Bağlantı hatası. Tekrar dene.';
        }
        wheelSpinBtn.disabled = false;
      } finally {
        wheelBusy = false;
      }
    });
  }

  if (wheelCopyKod && wheelResultKod) {
    wheelCopyKod.addEventListener('click', async () => {
      const kod = wheelResultKod.textContent || '';
      if (!kod) return;
      try {
        await navigator.clipboard.writeText(kod);
        wheelCopyKod.textContent = 'Kopyalandı';
        setTimeout(() => {
          wheelCopyKod.textContent = 'Kopyala';
        }, 1600);
      } catch (e) {
        wheelCopyKod.textContent = 'Seçip kopyala';
      }
    });
  }

  document.querySelectorAll('[data-order-countdown]').forEach((el) => {
    const until = Number(el.dataset.until || 0);
    const wrap = el.closest('[data-order-contact-wrap]');
    const tick = () => {
      const left = until - Math.floor(Date.now() / 1000);
      if (left <= 0) {
        if (wrap) wrap.remove();
        return;
      }
      const min = Math.floor(left / 60);
      const sec = String(left % 60).padStart(2, '0');
      el.textContent = min + ':' + sec;
      window.setTimeout(tick, 1000);
    };
    tick();
  });

  document.querySelectorAll('.order-card--fold').forEach((card) => {
    const head = card.querySelector('.order-card__head');
    const btn = card.querySelector('.order-card__expand');
    const label = btn ? btn.querySelector('.visually-hidden') : null;
    const setOpen = (open) => {
      card.classList.toggle('is-open', open);
      if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (label) label.textContent = open ? 'Detayı gizle' : 'Detayı göster';
    };
    if (head) {
      head.addEventListener('click', (e) => {
        if (e.target.closest('a, .order-card__expand')) return;
        setOpen(!card.classList.contains('is-open'));
      });
    }
    if (btn) {
      btn.addEventListener('click', () => {
        setOpen(!card.classList.contains('is-open'));
      });
    }
  });

  document.querySelectorAll('form.order-review').forEach((form) => {
    const area = form.querySelector('textarea[name="yorum"]');
    const counter = form.querySelector('[data-review-count]');
    const hint = form.querySelector('[data-star-hint]');
    const starLabels = {
      1: 'Kötü',
      2: 'Orta',
      3: 'İyi',
      4: 'Çok iyi',
      5: 'Mükemmel',
    };

    const syncCount = () => {
      if (!area || !counter) return;
      const max = Number(area.getAttribute('maxlength') || 500);
      const len = (area.value || '').length;
      counter.textContent = `${len}/${max}`;
    };

    const syncStarHint = () => {
      if (!hint) return;
      const checked = form.querySelector('input[name="yildiz"]:checked');
      if (!checked) {
        hint.textContent = '1–5 yıldız seç';
        return;
      }
      const v = Number(checked.value);
      hint.textContent = `${v} yıldız · ${starLabels[v] || ''}`;
    };

    if (area) {
      area.addEventListener('input', syncCount);
      syncCount();
    }
    form.querySelectorAll('input[name="yildiz"]').forEach((el) => {
      el.addEventListener('change', syncStarHint);
    });
    syncStarHint();
  });

  document.querySelectorAll('[data-kuryego-unavailable]').forEach((el) => {
    const msg =
      el.getAttribute('data-kuryego-message') ||
      'İşletmenizin bulunduğu bölgede şu anlık KuryeGO kuryesi bulunmamaktadır.';
    const show = (e) => {
      e.preventDefault();
      e.stopPropagation();
      showToast(msg);
    };
    el.addEventListener('click', show);
    el.addEventListener('pointerdown', show);
  });

  // Platform borç ödemesi + canlı kart önizleme
  const platformOdemeForm = document.getElementById('platformOdemeForm');
  if (platformOdemeForm) {
    const havaleBox = platformOdemeForm.querySelector('[data-debt-havale]');
    const cardBox = platformOdemeForm.querySelector('[data-debt-card]');
    const refWrap = platformOdemeForm.querySelector('[data-debt-ref-wrap]');
    const refInput = platformOdemeForm.querySelector('[data-debt-ref]');

    const syncDebtMethod = () => {
      const checked = platformOdemeForm.querySelector('[data-debt-method]:checked');
      const isHavale = checked && checked.value === 'havale_eft';
      const isKart = checked && checked.value === 'kredi_karti';
      if (havaleBox) havaleBox.hidden = !isHavale;
      if (cardBox) cardBox.hidden = !isKart;
      if (refWrap) refWrap.hidden = !isHavale;
      if (refInput) {
        if (isHavale) refInput.setAttribute('required', 'required');
        else refInput.removeAttribute('required');
      }
      ['kart_sahibi', 'kart_no', 'kart_skt', 'kart_cvv'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (isKart) el.setAttribute('required', 'required');
        else el.removeAttribute('required');
      });
    };

    platformOdemeForm.querySelectorAll('[data-debt-method]').forEach((el) => {
      el.addEventListener('change', syncDebtMethod);
    });
    syncDebtMethod();

    const ccName = platformOdemeForm.querySelector('[data-cc-name]');
    const ccNumber = platformOdemeForm.querySelector('[data-cc-number]');
    const ccExp = platformOdemeForm.querySelector('[data-cc-exp]');
    const ccCvv = platformOdemeForm.querySelector('[data-cc-cvv]');
    const ccBrand = platformOdemeForm.querySelector('[data-cc-brand]');
    const kartSahibi = document.getElementById('kart_sahibi');
    const kartNo = document.getElementById('kart_no');
    const kartSkt = document.getElementById('kart_skt');
    const kartCvv = document.getElementById('kart_cvv');

    const detectBrand = (digits) => {
      if (/^4/.test(digits)) return 'VISA';
      if (/^5[1-5]/.test(digits) || /^2(2|7)/.test(digits)) return 'MASTERCARD';
      if (/^3[47]/.test(digits)) return 'AMEX';
      if (/^9/.test(digits)) return 'TROY';
      return 'KART';
    };

    const formatCardGroups = (digits) => {
      const parts = [];
      for (let i = 0; i < 16; i += 1) parts.push(digits[i] || '•');
      return [
        parts.slice(0, 4).join(''),
        parts.slice(4, 8).join(''),
        parts.slice(8, 12).join(''),
        parts.slice(12, 16).join(''),
      ].join(' ');
    };

    const formatExpiry = (digits) => {
      const d = digits.slice(0, 4);
      if (d.length <= 2) return d;
      return d.slice(0, 2) + '/' + d.slice(2);
    };

    const syncCardPreview = () => {
      const name = (kartSahibi?.value || '').trim();
      if (ccName) ccName.textContent = name || 'AD SOYAD';

      if (kartNo) {
        const raw = kartNo.value;
        const digits = raw.replace(/\D/g, '').slice(0, 16);
        const grouped = digits.replace(/(\d{4})(?=\d)/g, '$1 ').trim();
        if (raw !== grouped) {
          const prev = kartNo.selectionStart ?? grouped.length;
          const digitsBefore = raw.slice(0, prev).replace(/\D/g, '').length;
          kartNo.value = grouped;
          let caret = 0;
          let seen = 0;
          while (caret < grouped.length && seen < digitsBefore) {
            if (/\d/.test(grouped[caret])) seen += 1;
            caret += 1;
          }
          try {
            kartNo.setSelectionRange(caret, caret);
          } catch (err) {}
        }
        if (ccNumber) ccNumber.textContent = formatCardGroups(digits);
        if (ccBrand) ccBrand.textContent = detectBrand(digits);
      }

      if (kartSkt) {
        const raw = kartSkt.value;
        const digits = raw.replace(/\D/g, '').slice(0, 4);
        const formatted = formatExpiry(digits);
        if (raw !== formatted) {
          const prev = kartSkt.selectionStart ?? formatted.length;
          const digitsBefore = raw.slice(0, prev).replace(/\D/g, '').length;
          kartSkt.value = formatted;
          let caret = 0;
          let seen = 0;
          while (caret < formatted.length && seen < digitsBefore) {
            if (/\d/.test(formatted[caret])) seen += 1;
            caret += 1;
          }
          try {
            kartSkt.setSelectionRange(caret, caret);
          } catch (err) {}
        }
        if (ccExp) {
          if (!digits) ccExp.textContent = 'AA/YY';
          else {
            const ay = digits.slice(0, 2).padEnd(2, '•');
            const yy = digits.length > 2 ? digits.slice(2).padEnd(2, '•') : '••';
            ccExp.textContent = `${ay}/${yy}`;
          }
        }
      }

      const cvv = (kartCvv?.value || '').replace(/\D/g, '').slice(0, 3);
      if (kartCvv && kartCvv.value !== cvv) kartCvv.value = cvv;
      if (ccCvv) ccCvv.textContent = cvv ? '•'.repeat(cvv.length) : '•••';
    };

    [kartSahibi, kartNo, kartSkt, kartCvv].forEach((el) => {
      if (!el) return;
      el.addEventListener('input', syncCardPreview);
      el.addEventListener('blur', syncCardPreview);
    });
    syncCardPreview();

    platformOdemeForm.addEventListener('submit', (e) => {
      const yontem = platformOdemeForm.querySelector('[data-debt-method]:checked')?.value;
      if (yontem !== 'kredi_karti') return;
      const fields = ['kart_sahibi', 'kart_no', 'kart_skt', 'kart_cvv'];
      for (const id of fields) {
        const el = document.getElementById(id);
        if (el && !String(el.value || '').trim()) {
          e.preventDefault();
          window.alert('Kart bilgilerini eksiksiz doldurmalısın.');
          el.focus();
          return;
        }
      }
      const sktDigits = (kartSkt?.value || '').replace(/\D/g, '');
      if (sktDigits.length !== 4) {
        e.preventDefault();
        window.alert('Son kullanma AA/YY formatında olmalı. Örn. 12/27');
        kartSkt?.focus();
        return;
      }
      const cvvDigits = (kartCvv?.value || '').replace(/\D/g, '');
      if (cvvDigits.length !== 3) {
        e.preventDefault();
        window.alert('CVV 3 haneli olmalı.');
        kartCvv?.focus();
      }
    });
  }

  // Müşteri: adrese tıklayınca kayıtlı adres listesi
  (function initLocationAddressPanel() {
    const menu = document.getElementById('locationMenu');
    const chip = document.getElementById('locationChip');
    const panel = document.getElementById('locationPanel');
    const backdrop = document.getElementById('locationPanelBackdrop');
    if (!menu || !chip || !panel || !chip.hasAttribute('data-location-toggle')) return;

    const openPanel = () => {
      panel.hidden = false;
      if (backdrop) backdrop.hidden = false;
      menu.classList.add('is-open');
      chip.setAttribute('aria-expanded', 'true');
      document.body.classList.add('location-panel-open');
    };

    const closePanel = () => {
      panel.hidden = true;
      if (backdrop) backdrop.hidden = true;
      menu.classList.remove('is-open');
      chip.setAttribute('aria-expanded', 'false');
      document.body.classList.remove('location-panel-open');
    };

    chip.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (panel.hidden) openPanel();
      else closePanel();
    });

    menu.querySelectorAll('[data-location-close]').forEach((el) => {
      el.addEventListener('click', () => closePanel());
    });

    document.addEventListener('click', (e) => {
      if (!menu.classList.contains('is-open')) return;
      if (e.target.closest('#locationMenu')) return;
      closePanel();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && menu.classList.contains('is-open')) {
        closePanel();
      }
    });
  })();

  // Misafir ziyaretçi: teslimat adresi chip'ine yaklaşık konum yaz
  (function initGuestLocationChip() {
    const chip = document.getElementById('locationChip');
    const labelEl = document.getElementById('locationChipLabel');
    if (!chip || !labelEl || !chip.hasAttribute('data-guest-location')) return;

    const api = chip.getAttribute('data-konum-api') || '';
    const storageKey = 'hg_guest_location_v1';
    const setLabel = (text) => {
      const t = String(text || '').trim();
      if (!t) return;
      labelEl.textContent = t.length > 48 ? t.slice(0, 45) + '…' : t;
      chip.classList.add('is-located');
    };

    try {
      const cached = JSON.parse(localStorage.getItem(storageKey) || 'null');
      if (cached && cached.label && cached.ts && Date.now() - cached.ts < 6 * 60 * 60 * 1000) {
        setLabel(cached.label);
        return;
      }
    } catch (e) {}

    if (!navigator.geolocation || !api) {
      setLabel('Teslimat adresi seçin');
      return;
    }

    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        try {
          const lat = pos.coords.latitude;
          const lon = pos.coords.longitude;
          const res = await fetch(
            api + '?lat=' + encodeURIComponent(String(lat)) + '&lon=' + encodeURIComponent(String(lon)),
            { headers: { Accept: 'application/json' } }
          );
          const data = await res.json();
          if (data && data.ok && data.label) {
            setLabel(data.label);
            try {
              localStorage.setItem(
                storageKey,
                JSON.stringify({
                  label: data.label,
                  label_full: data.label_full || data.label,
                  il: data.il || '',
                  ilce: data.ilce || '',
                  mahalle: data.mahalle || '',
                  lat,
                  lon,
                  ts: Date.now(),
                })
              );
            } catch (e) {}
            return;
          }
        } catch (e) {}
        setLabel('Teslimat adresi seçin');
      },
      () => {
        setLabel('Teslimat adresi seçin');
      },
      { enableHighAccuracy: false, timeout: 10000, maximumAge: 10 * 60 * 1000 }
    );
  })();

  const orderContact = document.getElementById('orderContact');
  if (orderContact) {
    const storeEl = document.getElementById('orderContactStore');
    const nextBtn = document.getElementById('orderContactNext');
    const sendBtn = document.getElementById('orderContactSend');
    const noteEl = document.getElementById('orderContactNote');
    const offlineLead = document.getElementById('orderContactOfflineLead');
    const doneEl = document.getElementById('orderContactDone');
    const callLead = document.getElementById('orderContactCallLead');
    const callLink = document.getElementById('orderContactCall');
    const steps = orderContact.querySelectorAll('[data-order-contact-step]');
    let orderId = 0;
    let busy = false;

    const showStep = (name) => {
      steps.forEach((step) => {
        step.hidden = step.getAttribute('data-order-contact-step') !== name;
      });
    };

    const selectedTopic = () => orderContact.querySelector('input[name="order_contact_konu"]:checked');

    const closeContact = () => {
      orderContact.hidden = true;
      document.body.classList.remove('order-contact-open');
    };

    document.querySelectorAll('[data-order-contact]').forEach((btn) => {
      btn.addEventListener('click', () => {
        orderId = Number(btn.dataset.orderId || 0);
        if (storeEl) storeEl.textContent = (btn.dataset.store || '') + ' · #' + orderId;
        orderContact.querySelectorAll('input[name="order_contact_konu"]').forEach((input) => {
          input.checked = false;
        });
        if (noteEl) noteEl.value = '';
        if (nextBtn) nextBtn.disabled = true;
        if (callLink) {
          callLink.hidden = true;
          callLink.removeAttribute('href');
        }
        showStep('pick');
        orderContact.hidden = false;
        document.body.classList.add('order-contact-open');
      });
    });

    orderContact.querySelectorAll('[data-order-contact-close]').forEach((el) => {
      el.addEventListener('click', closeContact);
    });

    orderContact.querySelectorAll('input[name="order_contact_konu"]').forEach((input) => {
      input.addEventListener('change', () => {
        if (nextBtn) nextBtn.disabled = !selectedTopic();
      });
    });

    orderContact.querySelectorAll('[data-order-contact-back]').forEach((el) => {
      el.addEventListener('click', () => showStep('pick'));
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && orderContact && !orderContact.hidden) closeContact();
    });

    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        const topic = selectedTopic();
        if (!topic) return;
        const label = topic.closest('label')?.querySelector('span')?.textContent || '';
        if (topic.value === 'diger') {
          submitContact('diger', '');
          return;
        }
        if (offlineLead) {
          offlineLead.textContent = label + ' bilinen bir konu. Ekibimiz siparişin üzerinden sana çevrimdışı dönüş yapacak.';
        }
        showStep('offline');
        if (noteEl) noteEl.focus();
      });
    }

    const submitContact = async (konu, notlar) => {
      if (busy || !sendBtn) return;
      busy = true;
      sendBtn.disabled = true;
      nextBtn.disabled = true;
      const form = new FormData();
      form.append('csrf_token', orderContact.dataset.csrf || '');
      form.append('siparis_id', String(orderId));
      form.append('konu', konu);
      form.append('notlar', notlar);
      try {
        const res = await fetch(orderContact.dataset.url || '', {
          method: 'POST',
          body: form,
          headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        if (!data.ok) {
          if (doneEl) doneEl.textContent = data.message || 'Talep gönderilemedi.';
          showStep('done');
          return;
        }
        if (data.kanal === 'restoran' && data.telefon && callLink && callLead) {
          callLead.textContent = data.message || '';
          callLink.href = 'tel:' + data.telefon;
          callLink.hidden = false;
          callLink.textContent = (data.isletme || 'Restoran') + ' · ' + data.telefon;
          showStep('call');
          return;
        }
        if (doneEl) doneEl.textContent = data.message || '';
        showStep('done');
      } catch (e) {
        if (doneEl) doneEl.textContent = 'Bağlantı hatası. Tekrar dene.';
        showStep('done');
      } finally {
        busy = false;
        sendBtn.disabled = false;
        nextBtn.disabled = !selectedTopic();
      }
    };

    if (sendBtn) {
      sendBtn.addEventListener('click', () => {
        const topic = selectedTopic();
        if (!topic || topic.value === 'diger') return;
        submitContact(topic.value, noteEl ? noteEl.value.trim() : '');
      });
    }
  }
});
