/**
 * richterhofOS – Anbauplan: mehrere Felder auf einmal füllen, Vorjahr
 * übernehmen und live mitzählen, wie viele Flächen je Kultur geplant sind.
 */
(function (Drupal, once, drupalSettings) {
  const zahl = (n, s = 2) => n.toLocaleString('de-AT', { minimumFractionDigits: s, maximumFractionDigits: s });
  const esc = (t) => t.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // Anbauzeit aus dem Kulturnamen raten (gleiche Regeln wie am Server).
  const raten = (kultur) => {
    const k = (kultur || '').trim().toLowerCase();
    const cfg = (drupalSettings && drupalSettings.richterhofosAnbau) || { herbst: [], mehrjaehrig: [] };
    if (!k) {
      return '';
    }
    if (cfg.mehrjaehrig.some((t) => k.includes(t))) {
      return 'mehrjaehrig';
    }
    if (cfg.herbst.some((t) => k.includes(t))) {
      return 'herbst';
    }
    return 'fruehjahr';
  };

  Drupal.behaviors.richterhofosAnbauplan = {
    attach(context) {
      once('rh-anbauplan', 'form.rh-anbauplan', context).forEach((form) => {
        const zeilen = () => Array.from(form.querySelectorAll('.rh-plantabelle tbody tr'));
        const feld = (tr) => tr.querySelector('.rh-plan-kultur');
        const anbau = (tr) => tr.querySelector('.rh-plan-anbau');
        // Anbau nachziehen, außer er wurde in dieser Zeile von Hand gewählt.
        const anbauSetzen = (tr) => {
          const a = anbau(tr);
          if (a && !a.dataset.vonHand) {
            a.value = raten(feld(tr).value);
          }
        };
        form.querySelectorAll('.rh-plan-anbau').forEach((a) => {
          a.addEventListener('change', () => { a.dataset.vonHand = '1'; zaehlen(); });
        });
        const live = form.querySelector('.rh-plan-live');

        const zaehlen = () => {
          if (!live) {
            return;
          }
          const je = {};
          const termine = { herbst: 0, fruehjahr: 0, mehrjaehrig: 0 };
          let geplant = 0;
          let ha = 0;
          let alle = 0;
          zeilen().forEach((tr) => {
            const eingabe = feld(tr);
            if (!eingabe) {
              return;
            }
            alle += 1;
            const k = eingabe.value.trim();
            const h = parseFloat((tr.querySelector('.rh-ha') || {}).dataset?.ha || '0') || 0;
            tr.classList.toggle('is-geplant', k !== '');
            if (k === '') {
              return;
            }
            geplant += 1;
            ha += h;
            const a = anbau(tr) ? anbau(tr).value : '';
            if (a in termine) {
              termine[a] += 1;
            }
            je[k] = je[k] || { n: 0, ha: 0 };
            je[k].n += 1;
            je[k].ha += h;
          });
          const teile = Object.keys(je)
            .sort((a, b) => je[b].ha - je[a].ha || a.localeCompare(b, 'de'))
            .map((k) => `<span class="rh-chip">${esc(k)} <b>${je[k].n}</b> <small>${zahl(je[k].ha)} ha</small></span>`);
          live.innerHTML = `<strong>${geplant} von ${alle} Feldern geplant</strong> · ${zahl(ha)} ha`
            + (alle - geplant ? ` · <span class="rh-leer">${alle - geplant} noch offen</span>` : ' ✓')
            + `<div class="rh-plan-termine">🍂 Herbst: <b>${termine.herbst}</b> · 🌱 Frühjahr: <b>${termine.fruehjahr}</b> · ♾ mehrjährig: <b>${termine.mehrjaehrig}</b></div>`
            + (teile.length ? `<div class="rh-chips">${teile.join('')}</div>` : '');
          live.classList.add('is-aktiv');
        };

        const alle = form.querySelector('.rh-alle-felder');
        if (alle) {
          alle.addEventListener('change', () => {
            form.querySelectorAll('.rh-feld-wahl').forEach((b) => { b.checked = alle.checked; });
          });
        }

        const setzen = form.querySelector('.rh-sammel-setzen');
        const sammel = form.querySelector('.rh-sammel-kultur');
        if (setzen && sammel) {
          const ausfuehren = () => {
            const k = sammel.value.trim();
            const markiert = zeilen().filter((tr) => tr.querySelector('.rh-feld-wahl:checked'));
            if (!k || !markiert.length) {
              sammel.focus();
              return;
            }
            markiert.forEach((tr) => {
              feld(tr).value = k;
              if (anbau(tr)) {
                delete anbau(tr).dataset.vonHand;
              }
              anbauSetzen(tr);
              tr.querySelector('.rh-feld-wahl').checked = false;
              tr.classList.remove('rh-uebernommen');
            });
            if (alle) {
              alle.checked = false;
            }
            zaehlen();
          };
          setzen.addEventListener('click', ausfuehren);
          // Enter im Sammelfeld soll nicht das Formular abschicken.
          sammel.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              ausfuehren();
            }
          });
        }

        const vorjahr = form.querySelector('.rh-sammel-vorjahr');
        if (vorjahr) {
          vorjahr.addEventListener('click', () => {
            zeilen().forEach((tr) => {
              const vj = tr.querySelector('.rh-vorjahr');
              if (vj && feld(tr) && feld(tr).value.trim() === '') {
                feld(tr).value = vj.dataset.kultur;
                anbauSetzen(tr);
                tr.classList.add('rh-uebernommen');
              }
            });
            zaehlen();
          });
        }

        form.addEventListener('input', (e) => {
          if (e.target.classList.contains('rh-plan-kultur')) {
            anbauSetzen(e.target.closest('tr'));
            zaehlen();
          }
        });
        zaehlen();
      });
    },
  };
})(Drupal, once, drupalSettings);
