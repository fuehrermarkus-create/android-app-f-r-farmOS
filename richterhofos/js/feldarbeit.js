/**
 * richterhofOS – Feldarbeit: Richtwert für Wirtschaftsdünger übernehmen.
 */
(function (Drupal, once) {
  Drupal.behaviors.richterhofosRichtwert = {
    attach(context) {
      once('rh-richtwert', 'select.rh-richtwert', context).forEach((auswahl) => {
        let werte = {};
        try { werte = JSON.parse(auswahl.dataset.richtwerte || '{}'); } catch (e) { return; }
        const form = auswahl.closest('form');
        const feld = (name) => form.querySelector(`[name="${name}"]`);
        let zuletzt = null;
        auswahl.addEventListener('change', () => {
          const w = werte[auswahl.value];
          if (!w) { return; }
          const [name, von, bis, einheit, art] = w;
          const duenger = feld('duengung[duenger]');
          if (duenger && (!duenger.value || duenger.dataset.rhAuto === '1')) {
            duenger.value = name; duenger.dataset.rhAuto = '1';
          }
          const n = feld('duengung[n_gehalt]');
          const mitte = String((von + bis) / 2).replace('.', ',');
          if (n && (!n.value || n.value === zuletzt)) {
            n.value = (von + bis) / 2; zuletzt = n.value;
          }
          const e = feld('duengung[menge][einheit]');
          if (e) { e.value = einheit; e.dispatchEvent(new Event('change', { bubbles: true })); }
          const radio = form.querySelector(`input[name="duengung[duengerart]"][value="${art}"]`);
          if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
          auswahl.title = `${name}: ${von}–${bis} kg N/${einheit}, übernommen ${mitte}`;
        });
      });
    },
  };
})(Drupal, once);

/**
 * richterhofOS – laufende Summe: ausgewählte Felder, Hektar und Menge.
 */
(function (Drupal, once) {
  const zahl = (v) => {
    const x = parseFloat(String(v || '').replace(',', '.'));
    return Number.isFinite(x) ? x : null;
  };
  const de = (x, stellen = 2) => x.toLocaleString('de-AT', { minimumFractionDigits: 0, maximumFractionDigits: stellen });

  Drupal.behaviors.richterhofosSumme = {
    attach(context) {
      once('rh-summe', 'form.rh-feldarbeit', context).forEach((form) => {
        const leiste = form.querySelector('.rh-auswahlsumme');
        if (!leiste) { return; }
        const wert = (name) => { const el = form.querySelector(`[name="${name}"]`); return el ? el.value : ''; };
        const gewaehlt = (name) => { const el = form.querySelector(`[name="${name}"]:checked`); return el ? el.value : ''; };

        const rechnen = () => {
          const boxen = Array.from(form.querySelectorAll('input[type=checkbox][data-ha]:checked'));
          const ha = boxen.reduce((s, b) => s + (zahl(b.dataset.ha) || 0), 0);
          if (!boxen.length) { leiste.textContent = 'Noch keine Felder ausgewählt.'; leiste.classList.remove('is-aktiv'); return; }
          const teile = [`<strong>${boxen.length} ${boxen.length === 1 ? 'Feld' : 'Felder'} · ${de(ha)} ha</strong> ausgewählt`];
          const arbeit = gewaehlt('arbeit');
          if (arbeit === 'duengung' || arbeit === 'pflanzenschutz' || arbeit === 'aussaat') {
            const m = zahl(wert(`${arbeit}[menge][wert]`));
            const e = wert(`${arbeit}[menge][einheit]`) || '';
            const bezug = arbeit === 'aussaat' ? 'ha' : (gewaehlt(`${arbeit}[menge][bezug]`) || 'ha');
            if (m !== null && ha > 0) {
              const gesamt = bezug === 'gesamt' ? m : m * ha;
              const jeHa = bezug === 'gesamt' ? m / ha : m;
              if (arbeit === 'aussaat') {
                teile.push(e === 'kg' ? `Saatgut gesamt ${de(gesamt, 1)} kg` : `${de(jeHa)} ${e}`);
              } else {
                teile.push(`gesamt <strong>${de(gesamt, 1)} ${e}</strong> (${de(jeHa)} ${e}/ha)`);
              }
              if (arbeit === 'duengung') {
                const n = zahl(wert('duengung[n_gehalt]'));
                if (n !== null) {
                  const nJeEinheit = e === 'kg' ? n / 100 : n;
                  teile.push(`≈ <strong>${de(gesamt * nJeEinheit, 0)} kg N</strong> (${de(jeHa * nJeEinheit, 1)} kg N/ha)`);
                }
              }
            }
          }
          if (arbeit === 'ernte') {
            teile.push('Mengen je Feld im nächsten Schritt');
          }
          leiste.innerHTML = teile.join(' · ');
          leiste.classList.add('is-aktiv');
        };
        form.addEventListener('change', rechnen);
        form.addEventListener('input', rechnen);
        rechnen();
      });
    },
  };
})(Drupal, once);
