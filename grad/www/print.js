'use strict';
// Render a fresh sheet from the same prompts used on screen, without the answers.
(() => {
  const page = document.querySelector('#worksheet');
  const room = document.body.dataset.place;
  let blank = false;
  function header(section, title, intro) {
    return '<div class="brand"><b>Градчето</b>  /  '+section+'</div><h1>'+title+'</h1><p>'+intro+'</p>';
  }
  function puzzle() {
    const instructions = {
      school: 'Огради по един грешен отговор. После допиши своя щуротия на празния ред.',
      case: 'Кутията за тортата е празна! Огради най-добрия отговор на всеки въпрос. Подчертай уликата, която ти помогна.',
      store: 'Цените на редовете са за цялото количество. Събери ги, извади сбора от платеното и провери рестото.'
    };
    const extra = ['Как изглежда твоето дърво?', 'Как звучи твоят избор?', 'Какво още се побира там?', 'Какъв вкус има?', 'Какво ще кажеш в училище?'];
    return header($('.home').textContent, $('h1').textContent, instructions[room]) +
      tasks.map(([title, prompt, choices], i) => {
        let body;
        if (room === 'store') {
          const [, items, paid, offer] = baskets[i];
          body = '<p>'+items.map(([name,price]) => name+' — <b>'+price+'</b>').join('　·　')+'</p>'+
            '<p>Плащаш с <b>'+paid+'</b>. Получаваш <b>'+coins(offer)+'</b>. Точно ли е?　Да / Не</p>'+
            '<p class="fill">Сбор __________　　Вярно ресто __________ жълтици</p>';
        } else {
          body = '<p>'+prompt+'</p><div class="options">'+choices.map(c => '<span>'+c+'</span>').join('')+'</div>';
          if (room === 'school') body += '<div class="write">'+extra[i]+'<i></i></div>';
        }
        return '<section><h2>'+ (i+1) +'. '+title+'</h2>'+body+'</section>';
      }).join('');
  }
  function art() {
    const [prompt, path] = drawings[round];
    const drawing = blank ? '<svg viewBox="0 0 460 300" xmlns="http://www.w3.org/2000/svg"><path d="'+path+'" stroke="#333" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>' :
      '<img alt="" src="'+$('canvas').toDataURL()+'">';
    return header('Довърши белята  /  Лист '+(round+1), chapters[round], prompt) +
      '<div class="drawing">'+drawing+'</div><div class="write">Автор<i></i></div><h2>Какво се случи после?</h2><i></i><i></i><i></i>';
  }
  function hideAndSeek() {
    const signs = [
      ['Академията', '<circle cx="60" cy="50" r="20"/><path d="M60 36V50L71 57"/>'],
      ['Детективите', '<circle cx="54" cy="44" r="15"/><path d="M65 55L80 70"/>'],
      ['Магазинът', '<path d="M60 39C28 19 39 85 60 66C81 85 92 19 60 39L57 28Q73 24 72 33Z"/>'],
      ['Ателието', '<path d="M40 69L42 52L68 26L84 42L58 68ZM42 52L58 68M62 32L78 48M46 63L72 42"/>']
    ];
    return header('Игра за двама', 'Къде се скри Мърчо?', 'Оцветете къщичките. Изрежете четирите карти и малката карта с Мърчо по пунктира. Ако е нужно, помолете възрастен за помощ.') +
      '<div class="houses">'+signs.map(([name,sign]) => '<div><svg viewBox="0 0 120 90" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"><path d="M12 41L60 5L108 41H98V81H22V41ZM30 27V12H41V21"/>'+sign+'</svg>'+name+'</div>').join('')+'</div>'+
      '<div class="rules"><img src="assets/marcho.svg" alt="Мърчо"><div><h2>Кой ще го намери?</h2><p>1. Единият затваря очи. Другият скрива Мърчо под една от къщичките.</p><p>2. Търсачът отваря очи и посочва къща. Ако му трябва помощ, опиши знака върху картата, без да казваш името на къщата.</p><p>3. След три криеници си сменете ролите!</p></div></div>';
  }
  function prepare() {
    const html = room === 'art' ? art() : room ? puzzle() : hideAndSeek();
    page.innerHTML = html+'<footer>grad.zanimalnik.com<span>Градчето</span></footer>';
  }
  if (room) {
    document.querySelector('#print').onclick = () => {
      blank = room === 'art';
      window.print();
    };
  }
  window.addEventListener('beforeprint', prepare);
  window.addEventListener('afterprint', () => { blank = false; page.replaceChildren(); });
})();
