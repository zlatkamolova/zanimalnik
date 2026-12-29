'use strict';

const shop = (() => {
  const {stalls, build, ledgers, coins} = Market;
  const url = new URL(location.href);
  const parts = (url.searchParams.get('igra') || '').split('-');
  const choose = list => list[Math.floor(Math.random()*list.length)];
  const current = stalls.find(s => s.slug === parts[0]) || choose(stalls);
  const limit = parts[1] === '10' ? 10 : 20;

  function variant(stall, cap, previous) {
    const rows = ledgers(cap, stall.earlySale);
    let id;
    do {
      id = 1 + Math.floor(Math.random()*rows.length);
    } while (previous && cap === limit && stall === current &&
             rows[id-1][0] === rows[previous-1][0] && rows[id-1][1] === rows[previous-1][1]);
    return id;
  }
  const supplied = Number(parts[2]);
  const number = Number.isInteger(supplied) && supplied >= 1 && supplied <= ledgers(limit, current.earlySale).length
    ? supplied : variant(current, limit);
  function link(stall, cap, id) {
    const next = new URL(url);
    next.searchParams.set('igra', [stall.slug,cap,id].join('-'));
    return next;
  }
  // Save the variant, not the answers. Refresh and the print URL reproduce it.
  history.replaceState(null, '', link(current, limit, number));
  const game = build(current, limit, number);
  const menu = document.querySelector('#stalls');
  const icon = stall => '<svg viewBox="0 0 100 100" aria-hidden="true"><use href="stalls.svg#'+stall.slug+'"/></svg>';
  const badge = document.querySelector('.portrait');
  badge.innerHTML = icon(current);
  badge.style.background = current.color;
  if (parts[0] === current.slug) document.title = current.title + ' · ' + document.title;
  document.querySelector('h1').textContent = current.title;
  document.querySelector('.story').textContent = 'Мърчо ти дава ' + coins(game.balance[0]) + '. ' + current.mission;
  document.querySelector('#cap').textContent = 'До ' + limit;
  document.querySelector('#change').onclick = () => menu.showModal();
  document.querySelector('#close').onclick = () => menu.close();
  menu.querySelector('[value="'+limit+'"]').checked = true;
  function play(stall, cap) {
    const next = link(stall, cap, variant(stall,cap,number));
    next.hash = '';
    location.assign(next);
  }
  function selectedLevel() {
    return Number(menu.querySelector('input:checked').value);
  }
  for (const stall of stalls) {
    const option = document.createElement('button');
    option.className = 'stall';
    option.innerHTML = '<span style="background:'+stall.color+'">'+icon(stall)+'</span>'+stall.title;
    option.onclick = () => play(stall, selectedLevel());
    document.querySelector('#choices').append(option);
  }
  const surprise = cap => play(choose(stalls.filter(s => s !== current)), cap);
  document.querySelector('#surprise').onclick = () => surprise(selectedLevel());
  document.querySelector('#again').onclick = () => play(current,limit);
  return {...game, surprise: () => surprise(limit)};
})();
