'use strict';
// GoatCounter's /count pixel, with only the fields needed for totals.
// The deploy step inserts the public endpoint. Local copies stay disabled.
(() => {
  const endpoint = '';
  if (!endpoint || location.origin !== 'https://grad.zanimalnik.com' ||
      window.top !== window || navigator.doNotTrack === '1' || navigator.globalPrivacyControl) return;

  // Read only the static page metadata, never location.search or document.referrer.
  const path = new URL(document.querySelector('link[rel=canonical]').href).pathname;
  const title = document.title;
  let game = 'krienitsa', name = 'Криеница';
  function send(key, label, event = false) {
    const params = new URLSearchParams({p: key, t: label, ns: 'true'});
    if (event) params.set('e', 'true');
    if (navigator.webdriver) params.set('b', '153');
    fetch(endpoint + '?' + params, {
      mode: 'no-cors', credentials: 'omit', referrerPolicy: 'no-referrer',
      cache: 'no-store', keepalive: true
    }).catch(() => {}); // Play and print even when analytics is blocked.
  }

  window.gradStats = {
    select(id, label, resumed = false) {
      // Only identifiers from the built-in game catalogue.
      game = id;
      name = label;
      if (!resumed) send('start' + path + game, 'Начало · ' + name, true);
    },
    finish() { send('finish' + path + game, 'Финал · ' + name, true); },
    print() { send('print' + path + game, 'Печат · ' + name, true); },
    pet() { send('marcho/pet', 'Погалване на Мърчо', true); }
  };
  send(path, title);
})();
