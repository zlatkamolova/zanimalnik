'use strict';
const $ = selector => document.querySelector(selector);
const place = document.body.dataset.place;
const pageTitle = document.title;
const stories = place === 'store' ? [shop] : adventures;
let game = $('#game');
let progress = $('#progress');
let story, round, pages, tasks, letters, last;
function button(label, type, act) {
  const b = document.createElement('button');
  b.type = 'button'; b.className = type; b.textContent = label;
  b.addEventListener('click', act);
  return b;
}
// Keep each game's own controls (including unfinished drawings and typed letters)
// in this tab. The URL only identifies the story, never a child's answers.
const sessions = new Map();
function chooseStory(next) {
  if (next === story) return;
  if (story) {
    sessions.set(story, {game, progress, round, pages});
    const saved = sessions.get(next);
    const panel = saved?.game || game.cloneNode(false);
    const meter = saved?.progress || progress.cloneNode(true);
    game.replaceWith(panel);
    progress.replaceWith(meter);
    game = panel;
    progress = meter;
  }
  story = next;
  tasks = story.tasks;
  last = tasks.length;
  letters = place === 'school' ? tasks.map(t => t[2][t[3]][0]) : [];
  const saved = sessions.get(story);
  round = saved?.round ?? 0;
  pages = saved?.pages ?? (place === 'art' ? tasks.map(() => []) : []);
  if (place !== 'store') {
    document.title = story === stories[0] ? pageTitle : story.title + ' · ' + pageTitle;
    $('article h1').textContent = story.title;
    $('.story').textContent = story.intro;
    for (const option of $('#stories').children) {
      option.setAttribute('aria-pressed', String(option.dataset.id === story.id));
    }
  }
  selectGame(Boolean(saved));
  if (!saved) show(false);
}

function switchTo(next) {
  const url = new URL(location.href);
  url.searchParams.set('igra', next.id);
  history.replaceState(null, '', url);
  chooseStory(next);
  $('#stories').scrollIntoView({block:'nearest'});
  $('article h1').focus({preventScroll:true});
}

function nextStory() {
  const next = stories[(stories.indexOf(story) + 1) % stories.length];
  return button('Към „' + next.title + '“ →', 'next-story', () => switchTo(next));
}
function selectGame(resumed = false) {
  const item = place === 'store' ? shop.stall : story;
  window.gradStats?.select(item.slug || item.id, item.title, resumed);
}
function resetGame() {
  selectGame();
  round = 0;
  show();
}
function reward(title, text) {
  window.gradStats?.finish();
  game.className = 'end';
  game.innerHTML = '<img alt="" src="../assets/marcho.svg"><h2 tabindex="-1"></h2><p></p>';
  game.querySelector('h2').textContent = title;
  game.querySelector('p').textContent = text;
  if (place === 'store') {
    game.append(button('Към нов щанд →','go',shop.surprise), button('Реши пак същите задачи','repeat',resetGame));
  } else {
    game.append(button('Играй отново','go',resetGame), nextStory());
  }
  game.querySelector('h2').focus();
}

// Keep the clues available even after the player advances to the next chapter.
function tracker(count) {
  const panel = $('.tracker');
  if (place === 'school') {
    panel.innerHTML = '<b>Тайната дума</b><div class="slots">' + letters.map((letter, i) =>
      '<span>' + (i < count ? letter : '·') + '</span>').join('') + '</div>';
  } else if (place === 'case') {
    panel.innerHTML = '<b>Тефтер на детектива</b>' + (count ? '<ol>' + story.evidence.slice(0, count)
      .map(note => '<li>' + note + '</li>').join('') + '</ol>' : 'Още няма улики.');
  } else {
    panel.innerHTML = '<b>В кесията</b><strong>' + Market.coins(shop.balance[count]) + '</strong>';
  }
}

function spell() {
  game.innerHTML = '<h2 tabindex="-1"></h2><p>Натисни буквите по реда, в който ги събра.</p><div class="tracker"></div><div class="keys"></div><div class="feedback" role="status"></div>';
  game.querySelector('h2').textContent = story.finalTitle;
  tracker(last);
  let index = 0;
  for (const pos of [3,0,4,2,1]) {
    const key = button(letters[pos], 'pick', () => {
      if (letters[pos] !== letters[index]) {
        $('.feedback').textContent = 'Погледни следващата буква горе.';
        return;
      }
      key.disabled = true;
      key.classList.add('good');
      $('.slots').children[index++].classList.add('lit');
      $('.feedback').textContent = letters.slice(0,index).join('');
      if (index === last) reward(...story.ending);
    });
    $('.keys').append(key);
  }
}

function quiz([title, prompt, choices, correct, hint, success, ending]) {
  const finale = round === last;
  game.innerHTML = '<div class="tracker"></div><h2 tabindex="-1"></h2><p class="intro"></p><div class="answers"></div><div class="feedback" role="status"></div>';
  tracker(round);
  game.querySelector('h2').textContent = title;
  $('.intro').textContent = (place === 'school' ? 'Отговори грешно! ' : '') + prompt;
  choices.forEach((name, i) => {
    const b = button(name, 'pick', () => {
      if (i !== correct) {
        b.classList.add('tried');
        $('.feedback').textContent = hint;
        $('.feedback').scrollIntoView({block:'nearest'});
        return;
      }
      if (finale) return reward(success, ending);
      b.classList.add('good');
      for (const option of $('.answers').children) option.disabled = true;
      tracker(round + 1);
      $('.feedback').textContent = success;
      const go = button(round === last - 1 ? 'Към финала →' : 'Продължи →', 'go', () => {
        round++;
        show();
      });
      game.append(go);
      go.focus({preventScroll:true});
      go.scrollIntoView({block:'nearest'});
    });
    $('.answers').append(b);
  });
}

function paint(sheet, index) {
  const ctx = sheet.getContext('2d');
  ctx.setTransform(2,0,0,2,0,0);
  ctx.lineJoin = ctx.lineCap = 'round';
  ctx.fillStyle = 'white'; ctx.fillRect(0,0,460,300);
  ctx.strokeStyle = '#513424'; ctx.lineWidth = 4;
  ctx.stroke(new Path2D(tasks[index][1]));
  for (const {color,points} of pages[index]) {
    ctx.strokeStyle = color; ctx.lineWidth = 5; ctx.beginPath();
    ctx.moveTo(...points[0]); ctx.lineTo(points[0][0]+.01,points[0][1]);
    for (const point of points) ctx.lineTo(...point);
    ctx.stroke();
  }
}
function picture(index) {
  const canvas = document.createElement('canvas');
  canvas.width = 920;
  canvas.height = 600;
  paint(canvas, index);
  return canvas.toDataURL();
}

// Reopening the shelf after editing a drawing isn't a second completion.
const finishedBooks = new Set();
function book() {
  if (!finishedBooks.has(story)) {
    finishedBooks.add(story);
    window.gradStats?.finish();
  }
  game.className = 'end';
  game.innerHTML = '<h2 tabindex="-1">Моята книжка</h2><p>Разкажи историята от началото до края. Избери рисунка, за да я довършиш.</p><div class="shelf"></div>';
  story.chapters.forEach((name, i) => {
    const cover = button((i+1) + '. ' + name,'cover', () => { round = i; show(); });
    const img = new Image();
    img.alt = '';
    img.src = picture(i);
    cover.prepend(img);
    $('.shelf').append(cover);
  });
  game.append(button('Печат на книжката','go', () => location.hash = 'knizhka'), nextStory());
  game.querySelector('h2').focus();
}
function studio() {
  game.innerHTML = '<h2 tabindex="-1"></h2><p class="intro"></p><canvas width="920" height="600" aria-label="Лист за рисуване"></canvas><div class="colors"></div><div class="tools"></div><p role="status" id="notice"></p>';
  game.querySelector('h2').textContent = story.chapters[round];
  $('.intro').textContent = tasks[round][0];
  const sheet = $('canvas');
  let ink, active;
  const strokes = pages[round];
  const palette = {'Синьо':'#2454a8','Червено':'#d63030','Оранжево':'#f68421','Жълто':'#f4c51d','Зелено':'#208954','Лилаво':'#7f3d9b','Черно':'#282323'};
  for (const [name,color] of Object.entries(palette)) {
    const b = button('', 'color', () => {
      ink = color;
      for (const option of $('.colors').children) option.setAttribute('aria-pressed',String(option===b));
    });
    b.title = name; b.setAttribute('aria-label',name); b.style.background = color;
    $('.colors').append(b);
  }
  $('.color').click();
  function point(e) {
    const box = sheet.getBoundingClientRect();
    return [(e.clientX-box.left)*460/box.width,(e.clientY-box.top)*300/box.height];
  }
  sheet.onpointerdown = e => {
    if (active !== undefined) return;
    sheet.setPointerCapture(e.pointerId); active = e.pointerId;
    strokes.push({color:ink,points:[point(e)]}); paint(sheet, round);
  };
  sheet.onpointermove = e => {
    if (active!==e.pointerId) return;
    strokes.at(-1).points.push(point(e)); paint(sheet, round);
  };
  sheet.onlostpointercapture = e => { if (active === e.pointerId) active = undefined; };
  $('.tools').append(button('↶ Върни', 'tool', () => { strokes.pop();paint(sheet, round); }),
    button('Запази рисунка','tool', () => {
      const a = document.createElement('a');
      a.href = sheet.toDataURL(); a.download = 'gradcheto-' + (story === stories[0] ? '' : story.id + '-') + (round+1) + '.png'; a.click();
      $('#notice').textContent='Рисунката се сваля на твоето устройство.';
     }), button('Печат на рисунка', 'tool', () => location.hash = 'risunka'));
  $('.tools').append(button('Празен лист', 'tool', () => location.hash = 'list'));
  if (round > 0) $('.tools').append(button('← Предишен', 'tool', () => { round--; show(); }));
  $('.tools').append(button(round === last - 1 ? 'Виж книжката →' : 'Следващ лист →', 'go', () => {
    round++;
    show();
  }));
  paint(sheet, round);
}
function show(focus = true) {
  game.className = '';
  $('#round').textContent = round === last ? 'Финал' : (round+1) + ' от ' + last;
  $('#steps').innerHTML = tasks.map((_, i) => i <= round ? '<span class="active"></span>' : '<span></span>').join('');
  if (place === 'art') round === last ? book() : studio();
  else if (round < last) quiz(tasks[round]);
  else if (place === 'school') spell();
  else quiz(story.finale);
  if (focus) {
    game.querySelector('h2').focus({preventScroll:true});
    progress.scrollIntoView({block:'nearest'});
    if (game.getBoundingClientRect().top < 0) progress.scrollIntoView();
  }
}

if (place !== 'store') {
  $('article h1').tabIndex = -1;
  for (const item of stories) {
    const option = button(item.label, 'story-choice', () => switchTo(item));
    option.dataset.id = item.id;
    option.title = item.title;
    option.insertAdjacentHTML('afterbegin', '<svg aria-hidden="true" viewBox="0 0 64 64"><use href="../assets/stories.svg#'+item.id+'"/></svg>');
    $('#stories').append(option);
  }
}
const requested = new URL(location.href).searchParams.get('igra');
chooseStory(stories.find(item => item.id === requested) || stories[0]);
