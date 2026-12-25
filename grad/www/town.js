'use strict';
const $ = selector => document.querySelector(selector);
const game = $('#game');
const place = document.body.dataset.place;
const lessons = [
  ['Бележката на звънеца', 'На чина има недописана бележка. С какво можеш да пишеш в тетрадка?',
    ['Молив', 'Зебра', 'Химикалка'], 1, 'Това пише чудесно. Потърси нещо, което пасе трева.',
    'Зебрата остави цяла страница на райета! После прескочи чина и хукна към чешмата.'],
  ['Жадната зебра', 'Зебрата ти подава празна чаша. Какво можеш да ѝ налееш за пиене?',
    ['Вода', 'Сок', 'Вятър'], 2, 'Потърси нещо, което ще разроши гривата ѝ.',
    'Фууу! Зебрата кихна и отнесе и двама ви право в училищната кухня.'],
  ['Закуска на райета', 'Готвачът ви връчва две филии. Какво можеш да намажеш върху тях?',
    ['Ъгъл', 'Масло', 'Мед'], 0, 'Кое от трите ще откриеш на края на масата?',
    'Филиите станаха триъгълни. Едната посочи стълбите към кулата като стрелка.'],
  ['По стълбите', 'Стъпалата скърцат. Какво можеш да обуеш, за да стъпваш тихо?',
    ['Чорапи', 'Пантофи', 'Неделя'], 2, 'Потърси нещо, което стои в календара.',
    'В неделя училището е тихо. На пръсти стигнахте до звънеца. Коремът му къркори!'],
  ['Гладният звънец', 'Звънецът иска десерт. Какво можеш да изядеш с лъжичка?',
    ['Крем', 'Идея', 'Сладолед'], 1, 'Кое ти хрумва, точно когато няма с какво да го запишеш?',
    'Звънецът преглътна и светна. Сега чака да му кажеш тайната дума!']
];
const cases = [
  ['Кой надникна?', 'Само един е надникнал в кутията. Никой не е казвал как е украсена тортата. Кой се издаде?',
    ['Мечо — „Бях в градината.“', 'Зайо — „Видях Мечо навън.“', 'Пинго — „Дори не съм пипал черешката отгоре!“'], 2,
    'Кой знае какво има върху тортата?', 'Пинго знае за черешката. Това доказва, че е погледнал вътре. Да чуем какво е видял после.'],
  ['Следи в калта', 'Под прозореца свидетелят видял две успоредни следи от тесни колела. Между тях има малки лапи. Как е пътувала тортата?',
    ['С балон', 'С количка', 'В раница'], 1, 'Кое от трите има колела?', 'Точно така! Следваш двете бразди и отпечатъците от лапи до един разклон.'],
  ['На разклона', 'Коя пътека пази и двата вида следи от калта?',
    ['Към парка има само лапи.', 'Към реката има само следи от колела.', 'Към кметството има и лапи, и следи от колела.'], 2,
    'Потърси следите на превозното средство и на този, който го е бутал.', 'На прага има капка сметана. Вътре някой е забравил бележка на най-високия рафт.'],
  ['Високият рафт', 'Само най-високият може да свали бележката. Мечо е по-висок от Зайо, а Зайо е по-висок от Пинго. Кой ще помогне?',
    ['Мечо', 'Пинго', 'Зайо'], 0, 'Кой е по-висок дори от Зайо?', 'Мечо сваля бележката. Подписана е с лапа в шоколад.'],
  ['Последната улика', '„Преместих тортата, за да не се разтопи. На студено е. Щом отвориш вратата, светва лампичка. Мърчо.“ Къде ще провериш?',
    ['Във фурната', 'В хладилника', 'В шкафа с чорапи'], 1,
    'Къде държиш прясното мляко?', 'Тортата е цяла! Дори черешката е на мястото си. Преди да я разрежем, остава да обясниш какво се е случило.']
];
const evidence = ['Пинго видял черешката', 'Колела и лапи', 'Кметството', 'Бележка от рафта', 'Торта на студено'];
const coins = n => n === 1 ? '1 жълтица' : n + ' жълтици';
// Prices are signed changes to a single purse. The printed ledger uses the same transactions.
const market = [
  ['Първата покупка', 'Два лимона по 2 и захар за 1. Г-н Мошеников връща 14. Какво ресто ти се полага?', [-2,-2,-1], 0,
    'Събери цената на двата лимона и захарта. Извади сбора от 20.', 'Още една жълтица се криеше под лимона. Добре че провери!'],
  ['Нещо студено', 'Купуваш лед за 3 и мента за 2. Колко жълтици остават?', [-3,-2], 1,
    'Ледът и ментата струват общо 5. Погледни колко имаш в кесията.', 'Лимонадата е готова. Опашката също. Само чаши няма!'],
  ['Чаши за щанда', 'Вземаш четири чаши по 1 жълтица. Продавачът връща 7. Колко трябва да задържиш?', [-1,-1,-1,-1], 2,
    'Платеното минус четири е твоето ресто.', 'Върна излишната жълтица. Г-н Мошеников ти повери касата.'],
  ['Първите клиенти', 'Мечо и Зайо купуват по една лимонада за 3 жълтици всяка. Колко имаш след продажбата?', [3,3], 0,
    'Сега ти продаваш. Прибави парите на двамата към твоите.', 'Зайо си поръча и сламка. Мечо вече беше изпил своята лимонада. И тази на Зайо.'],
  ['Подаръкът', 'Купуваш звънче за парада за 9 жълтици. Колко ти остават за панделка?', [-9], 1,
    'Провери сумата след продажбата. Извади цената на звънчето.', 'Мърчо пробва звънчето. Събуди всички, освен себе си. Остана да го украсиш.']
];
const balance = [20];
const shopping = market.map(([title,prompt,changes,correct,hint,story], i) => {
  const end = changes.reduce((amount,change) => amount + change, balance[i]);
  balance.push(end);
  const choices = [end-1, end+1];
  choices.splice(correct, 0, end);
  const sum = changes.reduce((a,b) => a+b, 0);
  const math = balance[i] + (sum > 0 ? ' + ' : ' − ') + Math.abs(sum) + ' = ' + coins(end);
  return [title,prompt,choices.map(coins),correct,hint,math + '. ' + story];
});
const verdicts = {
  case: ['Доклад до кметството', 'Кое обяснение се подкрепя от всички улики?',
    ['Пинго е изял тортата.', 'Мечо е скрил тортата на рафта.', 'Мърчо е прибрал тортата на студено.'], 2,
    'Спомни си какво намери и кой подписа бележката.', 'Случаят е разкрит!', 'Мърчо ти връчва първото парче. „Следващия път ще сложа бележката в празната кутия. По-лесно се намира от рафта.“'],
  store: ['Последната покупка', 'Коя панделка можеш да купиш с точно останалите пари?',
    ['На точки за 2', 'На райета за 3', 'На звезди за 5'], 1,
    'Избери цената, която съвпада с остатъка в кесията.', 'Парадът потегли!', 'Звънчето звъни на раираната панделка. Кесията е празна. Мърчо предлага догодина да продавате и билети за тишина.']
};
const drawings = [
  ['Яйцето се пропука! Нарисувай кой се излюпи. Дай му таен знак, по който да го познаем накрая.', 'M143 253 Q116 212 144 152 L172 177 L197 142 L223 177 L251 150 L276 179 L313 150 Q346 221 302 256 Q280 280 220 281 Q164 280 143 253Z'],
  ['Героят ти извади от шапката ключ. Нарисувай ключа с тайния знак от първия лист.', 'M138 181 L156 273 Q224 297 301 273 L320 181 M138 181 C34 146 417 146 320 181 Q220 213 138 181 M151 236 Q230 258 306 236'],
  ['До шапката има следи. Нарисувай приятеля, който ги е оставил. Само той знае пътя до тайната врата.', 'M70 244 q-28 3 -22 -21 t34 1 t-12 20 M115 202 q-27 4 -19 -20 t31 2 t-12 18 M166 228 q-27 3 -23 -20 t33 0 t-10 20 M210 182 q-23 4 -19 -20 t32 0 t-13 20'],
  ['Пътят минава през езеро. Нарисувай двамата в лодката и платно с тайния знак, за да ги познаят от брега.', 'M72 201L380 201L322 270H130Z M221 201V42 M61 271q20 -14 40 0t40 0t40 0t40 0t40 0t40 0t40 0t40 0'],
  ['Ключът пасва! Зад вратата празнуват рождения ден на твоя герой. Нарисувай го със същия знак и избери кой носи тортата.', 'M82 267V103 Q82 30 157 30 H270 M82 265 H373 M82 103L33 60V211L82 267 M53 162a4 4 0 1 1 1 0']
];
const chapters = ['Излюпването', 'Шапката', 'По следите', 'На път', 'Тайната врата'];
const tasks = {school: lessons, case: cases, store: shopping, art: drawings}[place];
const pages = drawings.map(() => []);
let round = 0;
function button(label, type, act) {
  const b = document.createElement('button');
  b.type = 'button'; b.className = type; b.textContent = label;
  b.addEventListener('click', act);
  return b;
}
const letters = lessons.map(([, , choices, right]) => choices[right][0]);
const progress = $('#progress');
const last = tasks.length;
function resetGame() {
  round = 0;
  show();
}
function reward(title, text) {
  game.className = 'end';
  game.innerHTML = '<img alt="" src="../assets/marcho.svg"><h2 tabindex="-1"></h2><p></p>';
  game.querySelector('h2').textContent = title;
  game.querySelector('p').textContent = text;
  game.append(button('Играй отново','go',resetGame));
  game.querySelector('h2').focus();
}

// Keep the clues available even after the player advances to the next chapter.
function tracker(count) {
  const panel = $('.tracker');
  if (place === 'school') {
    panel.innerHTML = '<b>Тайната дума</b><div class="slots">' + letters.map((letter, i) =>
      '<span>' + (i < count ? letter : '·') + '</span>').join('') + '</div>';
  } else if (place === 'case') {
    panel.innerHTML = '<b>Тефтер на детектива</b>' + (count ? '<ol>' + evidence.slice(0, count)
      .map(note => '<li>' + note + '</li>').join('') + '</ol>' : 'Още няма улики.');
  } else {
    panel.innerHTML = '<b>В кесията</b><strong>' + coins(balance[count]) + '</strong>';
  }
}

function spell() {
  game.innerHTML = '<h2 tabindex="-1">Събуди звънеца!</h2><p>Натисни буквите по реда, в който ги събра.</p><div class="tracker"></div><div class="keys"></div><div class="feedback" role="status"></div>';
  tracker(last);
  let index = 0;
  for (const pos of [3,0,4,2,1]) {
    const key = button(letters[pos], 'pick', () => {
      if (pos !== index) {
        $('.feedback').textContent = 'Погледни следващата буква горе.';
        return;
      }
      key.disabled = true;
      key.classList.add('good');
      $('.slots').children[index++].classList.add('lit');
      $('.feedback').textContent = letters.slice(0,index).join('');
      if (index === last) reward('Дзъъън! Междучасие!', 'Звънецът си върна гласа. Сега се чува чак в съседното село. Зебрата иска да знае кога започва часът по рисуване на райета.');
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
  ctx.stroke(new Path2D(drawings[index][1]));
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

function book() {
  game.className = 'end';
  game.innerHTML = '<h2 tabindex="-1">Моята книжка</h2><p>Разкажи историята от началото до края. Избери рисунка, за да я довършиш.</p><div class="shelf"></div>';
  chapters.forEach((name, i) => {
    const cover = button((i+1) + '. ' + name,'cover', () => { round = i; show(); });
    const img = new Image();
    img.alt = '';
    img.src = picture(i);
    cover.prepend(img);
    $('.shelf').append(cover);
  });
  game.append(button('Печат на книжката','go', () => location.hash = 'knizhka'));
  game.querySelector('h2').focus();
}
function studio() {
  game.innerHTML = '<h2 tabindex="-1"></h2><p class="intro"></p><canvas width="920" height="600" aria-label="Лист за рисуване"></canvas><div class="colors"></div><div class="tools"></div><p role="status" id="notice"></p>';
  game.querySelector('h2').textContent = chapters[round];
  $('.intro').textContent = drawings[round][0];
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
      a.href = sheet.toDataURL(); a.download = 'gradcheto-'+(round+1)+'.png'; a.click();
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
  else quiz(verdicts[place]);
  if (focus) {
    game.querySelector('h2').focus({preventScroll:true});
    progress.scrollIntoView({block:'nearest'});
    if (game.getBoundingClientRect().top < 0) progress.scrollIntoView();
  }
}
show(false);
