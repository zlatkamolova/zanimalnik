'use strict';

const $ = selector => document.querySelector(selector);
const printCat = $('#printCat');
const cat = $('#cat');
const speech = $('.speech');
const hideSeek = $('#hideSeek');
const hint = $('#hint');
const doors = Array.from(document.querySelectorAll('.house'));
const mayor = $('#speaker').textContent;
const invitation = hideSeek.textContent;
const welcome = $('header p').textContent;
const remarks = [
  'Мррр! Още малко зад ухото, моля.',
  'На важно заседание съм. Заседнах на слънце.',
  'Ти нямаш ли домашни?',
  'Аз моите ги изядох. После разбрах, че са за утре.',
  'Обявявам днешния ден за утре. Така и двамата сме свободни.'
];
let taps = 0;
let reactionTimer;
let stroke;

function say(text, title = mayor) {
  $('#speaker').textContent = title;
  $('#meow').textContent = text;
  speech.classList.add('show');
  cat.classList.add('awake');
}

function purr() {
  clearTimeout(reactionTimer);
  cat.classList.add('purring');
  reactionTimer = setTimeout(() => cat.classList.remove('purring'), 1300);
}

cat.addEventListener('pointerdown', e => {
  if (!e.isPrimary || e.button !== 0) return;
  stroke = {id:e.pointerId, x:e.clientX, y:e.clientY, moved:false};
  cat.setPointerCapture(e.pointerId);
});

cat.addEventListener('pointermove', e => {
  if (!stroke || stroke.id !== e.pointerId || !e.buttons) return;
  if (!stroke.moved) {
    if (Math.hypot(e.clientX-stroke.x, e.clientY-stroke.y) < 7) return;
    stroke.moved = true;
    window.gradStats?.pet();
    say('Мррррр… Назначавам те за главен по чесането!');
  }
  purr();
});
function greet() {
  window.gradStats?.pet();
  say(remarks[taps++ % remarks.length]);
  purr();
}
cat.addEventListener('pointerup', e => {
  if (stroke?.id !== e.pointerId) return;
  if (!stroke.moved) greet();
  stroke = null;
});
cat.addEventListener('pointercancel', () => { stroke = null; });
// Keyboard and assistive activation have no preceding pointer gesture.
cat.addEventListener('click', e => { if (e.detail === 0) greet(); });

// Keep the gaze within the face, even when the pointer leaves the square.
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
document.addEventListener('pointermove', e => {
  if (cat.hidden || reducedMotion.matches || e.pointerType !== 'mouse') return;
  const box = cat.getBoundingClientRect();
  const x = e.clientX - box.left - box.width / 2;
  const y = e.clientY - box.top - box.height * .4;
  const distance = Math.max(50, Math.hypot(x, y));
  cat.style.setProperty('--look-x', 5 * x / distance + 'px');
  cat.style.setProperty('--look-y', 3 * y / distance + 'px');
  cat.style.setProperty('--tilt', 6 * x / distance + 'deg');
});

const clues = {
  school: 'Къде има голям часовник?',
  case: 'Потърси лупата на синия покрив.',
  store: 'Огледай се за червена ябълка.',
  art: 'От кой покрив стърчат моливи?'
};
const misses = {
  school: 'Само звънецът е тук. Огледай другите табели.',
  case: 'Лупата намери косъм! А къде са ушите?',
  store: 'Тук има само невидима жаба. Търси две уши!',
  art: 'Това са моливи! Моите уши са по-къси.'
};
let hidingPlace = null;
let remaining = [];
let revealTimer;

function hide() {
  const num = 4 - remaining.length;
  hidingPlace = remaining.pop();
  hidingPlace.classList.add('peeking');
  $('header p').textContent = 'Намери Мърчо!';
  say(num === 1 ? 'Над коя табела стърчат две уши?' : 'А сега къде съм?', 'Криеница · ' + num + ' от 3');
  hint.disabled = false;
}

function finish(won) {
  clearTimeout(revealTimer);
  revealTimer = null;
  hidingPlace.classList.remove('peeking', 'found');
  hidingPlace = null;
  cat.hidden = false;
  hint.hidden = printCat.hidden = true;
  hideSeek.textContent = won ? 'Още една игра!' : invitation;
  $('header p').textContent = welcome;
  say(won ? 'Три от три! Другия път ще си прибера и ушите.' : 'Ето ме! Хайде да разгледаме къщичките.');
  if (won) {
    window.gradStats?.finish();
    purr();
  }
  cat.focus({preventScroll:true});
}

hideSeek.onclick = () => {
  if (hidingPlace) return finish(false);
  window.gradStats?.select('krienitsa', 'Криеница');
  const choices = doors.slice();
  remaining = [];
  while (remaining.length < 3) {
    const index = Math.floor(Math.random() * choices.length);
    remaining.push(choices.splice(index, 1)[0]);
  }
  cat.hidden = true;
  hideSeek.textContent = 'Край';
  hint.hidden = printCat.hidden = false;
  hide();
  doors[0].focus({preventScroll:true});
};

hint.onclick = () => { $('#meow').textContent = clues[hidingPlace.dataset.id]; };
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && hidingPlace) finish(false);
});

for (const door of doors) {
  door.onclick = event => {
    if (!hidingPlace) {
      speech.classList.remove('show');
      return;
    }
    event.preventDefault();
    if (revealTimer) return;
    if (door !== hidingPlace) {
      $('#meow').textContent = misses[door.dataset.id];
      return;
    }
    door.classList.add('found');
    hint.disabled = true;
    $('#meow').textContent = 'Мяу! Намери ме!';
    revealTimer = setTimeout(() => {
      revealTimer = null;
      if (!remaining.length) return finish(true);
      door.classList.remove('peeking', 'found');
      hide();
    }, 1000);
  };
}
document.addEventListener('click', e => {
  if (!hidingPlace && !e.target.closest('#cat,.speech,.house')) speech.classList.remove('show');
});
