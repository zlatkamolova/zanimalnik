'use strict';
// Screen preview and native print share the same answer-free sheets.
(() => {
  const page = document.querySelector('#worksheet');
  const room = document.body.dataset.place;
  const controls = document.createElement('div');
  controls.id = 'paperNav';
  controls.innerHTML = '<button>← Към играта</button><button>Печат</button>';
  page.before(controls);
  function header(section, title, intro) {
    return '<div class="brand"><b>Градчето</b>  /  '+section+'</div><h1>'+title+'</h1><p>'+intro+'</p>';
  }
  function puzzle() {
    const instructions = {
      school: 'Звънецът си глътна гласа! Огради грешния отговор на всеки въпрос. Запиши първата му буква в квадратчето.',
      case: 'Зайо отвори кутията за тортата. Празна! Огради по един отговор. Подчертай уликите за последния си доклад.',
      store: room === 'store' ? $('.story').textContent + ' Записвай с колко пари продължаваш.' : ''
    };
    const finale = {
      school: 'Прочети буквите отгоре надолу. Какво трябва да кажеш на звънеца, за да започне междучасието?',
      case: 'Кой премести тортата и защо? Обясни на Зайо.',
      store: room === 'store' ? shop.finale[1] + ' ' + shop.finale[2].join(' · ') : ''
    };
    const label = room === 'store' ? 'Магазинът · До ' + shop.limit + ' · Лист №' + shop.number : $('.home').textContent;
    return header(label, $('h1').textContent, instructions[room]) +
      tasks.map(([title, prompt, choices], i) => {
        let body = '<p>'+prompt+'</p>';
        if (room === 'store') {
          body += '<div class="write">Сметка<i></i>В кесията<i></i></div>';
        } else {
          body += '<div class="options">'+choices.map(c => '<span>'+c+'</span>').join('')+'</div>';
          if (room === 'school') body += '<div class="letter"></div>';
        }
        return '<section><h2>'+ (i+1) +'. '+title+'</h2>'+body+'</section>';
      }).join('') + '<div class="final"><b>Финал</b>　'+finale[room]+(room==='store'?'':'<i></i>')+'</div>';
  }
  function art(i, blank) {
    const [prompt, path] = drawings[i];
    const drawing = blank ? '<svg viewBox="0 0 460 300" xmlns="http://www.w3.org/2000/svg"><path d="'+path+'" stroke="#333" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>' :
      '<img alt="Рисунка от лист '+(i+1)+'" src="'+picture(i)+'">';
    return header('Довърши белята  /  Лист '+(i+1)+' от '+drawings.length, chapters[i], prompt) +
      '<div class="drawing">'+drawing+'</div><div class="write">Автор<i></i></div><h2>'+(i === drawings.length-1 ? 'Как завърши историята?' : 'Какво се случи после?')+'</h2><i></i><i></i><i></i>';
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
  function render(mode) {
    let sheets;
    if (!room) sheets = [hideAndSeek()];
    else if (room !== 'art') sheets = [puzzle()];
    else if (mode === 'risunka' && round < drawings.length) sheets = [art(round, false)];
    else if (mode === 'list' && round < drawings.length) sheets = [art(round, true)];
    else sheets = drawings.map((_, i) => art(i, mode === 'pechat'));
    page.innerHTML = sheets.map(html => '<div class="sheet">'+html+'<footer>grad.zanimalnik.com<span>Градчето</span></footer></div>').join('');
  }
  let previousFocus;
  let previousTop = 0;
  function preview() {
    const mode = location.hash.slice(1);
    if (mode === 'pechat' || (room === 'art' && ['list','risunka','knizhka'].includes(mode))) {
      previousFocus = document.activeElement;
      previousTop = scrollY;
      render(mode);
      page.hidden = false;
      document.body.classList.add('preview');
      controls.firstChild.focus({preventScroll:true});
      window.scrollTo(0,0);
    } else if (!page.hidden) {
      document.body.classList.remove('preview');
      page.hidden = true;
      page.replaceChildren();
      previousFocus?.focus({preventScroll:true});
      window.scrollTo(0,previousTop);
    }
  }
  controls.firstChild.onclick = () => {
    history.replaceState(null, '', location.pathname + location.search);
    preview();
  };
  controls.lastChild.onclick = () => window.print();
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !page.hidden) controls.firstChild.click();
  });
  document.querySelector(room ? '#print' : '#printCat').onclick = () => location.hash = 'pechat';
  window.addEventListener('hashchange', preview);
  window.addEventListener('beforeprint', () => { if (page.hidden) render('risunka'); });
  window.addEventListener('afterprint', () => { if (page.hidden) page.replaceChildren(); });
  preview();
})();
