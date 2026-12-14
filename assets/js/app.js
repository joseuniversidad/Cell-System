document.addEventListener('DOMContentLoaded', () => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // Checkout: mostrar/ocultar dirección y datos de pago
  const toggle = (name, map) => {
    const radios = $$(`input[name="${name}"]`);
    const apply = () => {
      const v = (radios.find(r => r.checked) || {}).value;
      Object.entries(map).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (el) el.style.display = v === val ? '' : 'none';
      });
    };
    radios.forEach(r => r.addEventListener('change', apply));
  };
  toggle('delivery', { addressBox: 'envio' });
  toggle('payment', { transferBox: 'transferencia', cashBox: 'efectivo' });

  // Copiar al portapapeles
  $$('[data-copy]').forEach(btn => btn.addEventListener('click', () => {
    navigator.clipboard?.writeText(btn.dataset.copy);
    const old = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-check2"></i>';
    setTimeout(() => (btn.innerHTML = old), 1400);
  }));

  // Admin: menú lateral en móvil
  $('#sidebarToggle')?.addEventListener('click', () => $('.sidebar')?.classList.toggle('show'));
  $('#sidebarBackdrop')?.addEventListener('click', () => $('.sidebar')?.classList.remove('show'));

  // Galería del producto: miniaturas, flechas y deslizar con el dedo
  const mainImg = $('#mainImg');
  const thumbs = $$('.gallery-thumbs .thumb');
  if (mainImg && thumbs.length > 1) {
    let idx = 0;
    const show = i => {
      idx = (i + thumbs.length) % thumbs.length;
      mainImg.style.opacity = 0;
      setTimeout(() => {
        mainImg.src = thumbs[idx].dataset.src;
        mainImg.classList.toggle('is-photo', thumbs[idx].dataset.photo === '1');
        mainImg.style.opacity = 1;
      }, 120);
      thumbs.forEach((t, j) => t.classList.toggle('active', j === idx));
      thumbs[idx].scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
      const c = $('#galIdx'); if (c) c.textContent = idx + 1;
    };
    thumbs.forEach((t, i) => t.addEventListener('click', () => show(i)));
    $$('[data-gal]').forEach(b => b.addEventListener('click', () => show(idx + +b.dataset.gal)));
    let x0 = null;
    mainImg.parentElement.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; }, { passive: true });
    mainImg.parentElement.addEventListener('touchend', e => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) show(idx + (dx < 0 ? 1 : -1));
      x0 = null;
    });
  }

  // Admin: colores disponibles del producto
  const colorRows = $('#colorRows');
  if (colorRows) {
    const presets = Object.fromEntries($$('#colorPresets option').map(o => [o.value.toLowerCase(), o.dataset.hex]));
    const stockInput = $('input[name="stock"]');
    const total = $('#colorTotal');
    const refresh = () => {
      const rows = $$('[data-row]', colorRows).filter(r => !r.classList.contains('removed'));
      const sum = rows.reduce((s, r) => s + (parseInt($('[data-color-stock]', r).value) || 0), 0);
      if (stockInput) {
        stockInput.readOnly = rows.length > 0;
        if (rows.length) stockInput.value = sum;
      }
      // Con colores, el campo de texto "Color" sobra (se arma solo con los nombres)
      const colorField = $('input[name="color"]')?.closest('[class*="col-"]');
      if (colorField) colorField.style.display = rows.length ? 'none' : '';
      total.textContent = rows.length ? `${rows.length} color(es) · ${sum} unidad(es) en total (el stock general se calcula solo)` : '';
    };
    const wire = row => {
      const name = $('input[name$="[name]"]', row), hex = $('input[type=color]', row);
      name.addEventListener('input', () => { const h = presets[name.value.trim().toLowerCase()]; if (h) hex.value = h; });
      $('[data-color-stock]', row).addEventListener('input', refresh);
      const file = $('input[type=file]', row), lbl = file.closest('label');
      file.addEventListener('change', () => {
        if (!file.files[0]) return;
        lbl.querySelector('img, i')?.remove();
        const im = document.createElement('img'); im.src = URL.createObjectURL(file.files[0]); lbl.prepend(im);
      });
      $('[data-remove]', row)?.addEventListener('change', e => {
        row.classList.toggle('removed', e.target.checked);
        $$('input:not([type=hidden]):not([data-remove])', row).forEach(i => { if (i.type !== 'file') i.required = !e.target.checked; });
        refresh();
      });
      $('[data-del]', row)?.addEventListener('click', () => { row.remove(); refresh(); });
    };
    $$('[data-row]', colorRows).forEach(wire);
    $('#addColor').addEventListener('click', () => {
      const k = 'n' + Date.now();
      const tpl = $('#colorTpl').innerHTML.replaceAll('__K__', k);
      colorRows.insertAdjacentHTML('beforeend', tpl);
      const row = colorRows.lastElementChild;
      wire(row);
      $('input[name$="[name]"]', row).focus();
      refresh();
    });
    refresh();
  }

  // Admin: vista previa de fotos pegadas desde Google
  const urls = $('#image_urls'), urlPrev = $('#urlPreview');
  if (urls && urlPrev) {
    const upd = () => {
      urlPrev.innerHTML = '';
      urls.value.split(/\r?\n/).map(s => s.trim()).filter(s => /^(https?:|data:image\/)/i.test(s)).slice(0, 10).forEach(src => {
        const im = document.createElement('img');
        im.src = src; im.referrerPolicy = 'no-referrer';
        im.onerror = () => { im.style.opacity = .3; im.title = 'No se pudo previsualizar'; };
        urlPrev.appendChild(im);
      });
    };
    urls.addEventListener('input', upd);
    upd();
  }

  // Tienda: elegir color en la página del producto
  const colorRadios = $$('input[name="color_id"]');
  if (colorRadios.length) {
    const nameEl = $('#colorName'), note = $('#colorNote'), qty = $('#buyForm input[name="qty"]');
    const select = r => {
      nameEl.textContent = r.dataset.name;
      note?.classList.remove('show');
      $$('[data-stock-label]').forEach(el => {
        el.textContent = r.dataset.stockText;
        el.className = el.className.replace(/stock-\w+/g, '').trim() + ' ' + r.dataset.stockClass;
      });
      if (qty) { qty.max = r.dataset.stock; if (+qty.value > +r.dataset.stock) qty.value = r.dataset.stock; }
      if (r.dataset.image) {
        const thumb = $$('.gallery-thumbs .thumb').find(t => t.dataset.src === r.dataset.image);
        if (thumb) thumb.click();
        else if ($('#mainImg')) { $('#mainImg').src = r.dataset.image; $('#mainImg').classList.toggle('is-photo', r.dataset.photo === '1'); }
      }
    };
    colorRadios.forEach(r => r.addEventListener('change', () => select(r)));
    // Sin color elegido no se puede comprar
    $$('form#buyForm, button[form="buyForm"]').forEach(el => {
      const form = el.tagName === 'FORM' ? el : $('#buyForm');
      if (el.tagName === 'FORM') form.addEventListener('submit', e => {
        if (!colorRadios.some(r => r.checked)) {
          e.preventDefault();
          note?.classList.add('show');
          $('#colores')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      });
    });
  }

  // Admin: vista previa de fotos de galería
  const gal = $('#gallery'), galPrev = $('#galleryPreview');
  gal?.addEventListener('change', () => {
    galPrev.innerHTML = '';
    [...gal.files].forEach(f => {
      const im = document.createElement('img');
      im.src = URL.createObjectURL(f);
      galPrev.appendChild(im);
    });
  });

  // Admin: formulario de producto
  const catSel = $('#category_id');
  if (catSel) {
    const phoneOnly = $$('.phone-only'), accOnly = $$('.acc-only');
    const upd = () => {
      const type = catSel.selectedOptions[0]?.dataset.type;
      phoneOnly.forEach(el => (el.style.display = type === 'celular' ? '' : 'none'));
      accOnly.forEach(el => (el.style.display = type === 'accesorio' ? '' : 'none'));
    };
    catSel.addEventListener('change', upd);
    upd();
  }

  const price = $('#price'), disc = $('#discount_percent'), out = $('#finalPreview');
  if (price && disc && out) {
    const cur = out.dataset.currency || '';
    const upd = () => {
      const p = parseFloat(price.value) || 0, d = Math.min(100, Math.max(0, parseFloat(disc.value) || 0));
      const f = p * (1 - d / 100);
      out.textContent = `${cur}${f.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
      $('#discountRange') && ($('#discountRange').value = d);
    };
    [price, disc].forEach(el => el.addEventListener('input', upd));
    $('#discountRange')?.addEventListener('input', e => { disc.value = e.target.value; upd(); });
    upd();
  }

  const bat = $('#battery_health'), batOut = $('#batteryPreview');
  if (bat && batOut) {
    const upd = () => {
      const b = Math.min(100, Math.max(0, parseInt(bat.value) || 0));
      batOut.querySelector('.fill').style.width = b + '%';
      batOut.querySelector('.val').textContent = bat.value === '' ? '—' : b + '%';
      batOut.className = 'battery battery-lg ' + (b >= 85 ? 'bat-good' : b >= 70 ? 'bat-mid' : 'bat-low');
    };
    bat.addEventListener('input', upd);
    upd();
  }

  const img = $('#image'), prev = $('#imagePreview');
  img?.addEventListener('change', () => {
    const f = img.files[0];
    if (f && prev) { prev.src = URL.createObjectURL(f); prev.classList.remove('d-none'); }
  });

  // Confirmaciones
  $$('[data-confirm]').forEach(el => el.addEventListener('submit', e => {
    if (!confirm(el.dataset.confirm)) e.preventDefault();
  }));
});
