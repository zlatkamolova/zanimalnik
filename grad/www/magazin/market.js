'use strict';

// Each adventure has five transactions and a final purchase with the remaining coins.
// The same numbered variant always gives the same story, prices and printable sheet.
const Market = (() => {
  const stalls = [
    {
      slug: 'limonada', title: 'Лимонада за парада', color: '#ffdf78',
      mission: 'Отвори щанд за лимонада и събери пари за звънче с панделка за парада.',
      extra: 'захар',
      steps: [
        ['На пазара', 'лимони', 'Единият лимон е толкова кисел, че Мърчо го опита и си прибра мустаците.'],
        ['Ледена изненада', 'лед и мента', 'Ментата ухае чудесно. Ледът отказва да чака повече на слънце.'],
        ['Рестото за чашите', 'чаши', 'Г-н Мошеников брои на пръсти. За всеки случай провери и с пръстите на краката.'],
        ['Опашка за лимонада', 'лимонада', 'Мърчо предлага да продавате и кисели физиономии. Те вече са готови.'],
        ['Подарък за парада', 'звънче', 'Мърчо изпробва звънчето. Събуди всички освен себе си.']
      ],
      finish: ['Коя панделка', ['На точки', 'На райета', 'На звезди'], 'Парадът потегли!', 'Звънчето звъни, панделката се вее, а точно зад кмета марширува цял отряд кисели физиономии.']
    },
    {
      slug: 'drakon', title: 'Пекарна за дракони', color: '#ffb998',
      mission: 'Дракончето Пух пече курабийки с едно кихане. Спечели пари за престилка и я украси.',
      extra: 'масло',
      steps: [
        ['Преди изгрев', 'брашно', 'Пух си подаде носа от чувала. За миг всички го взеха за снежен дракон.'],
        ['Сладко тесто', 'мед и канела', 'Сложи канелата внимателно. Още не сме готови за кихане!'],
        ['Преди голямото кихане', 'тава', 'Ааапчих! Курабийките са готови. На една от тях има отпечатък от нос.'],
        ['Топли курабийки', 'курабийка', 'Първата поръчка е изпълнена. За втората Пух ще има нужда от щипка пипер.'],
        ['За майстора', 'престилка', 'Престилката има два джоба. Единият е за кърпички, а другият е за спешни курабийки.']
      ],
      finish: ['Коя нашивка', ['Пламъче', 'Облаче', 'Сърце'], 'Пух е майстор пекар!', 'На вратата вече пише „Топли курабийки всяка сутрин. В сезона на хремите работим и следобед.“']
    },
    {
      slug: 'poshta', title: 'Поща по въздуха', color: '#bfe8fb', earlySale: true,
      mission: 'Щъркелът Щрак разнася писма. Помогни му да купи пощенска чанта и значка.',
      extra: 'мастило',
      steps: [
        ['Първата пратка', 'пощенски картички', 'Щрак надписа първата картичка с клюн. Получи се чудесна дупка.'],
        ['Поздрави от площада', 'картичка', 'Една картичка пътува до другия край на света. Другата е за съседния комин.'],
        ['На гишето', 'пликове за писма', 'На всеки плик има място за марка и за малко тайнствено петънце.'],
        ['Време за полет', 'пощенска марка', 'Щрак излетя. Забрави само едно нещо. Писмата.'],
        ['Джоб за писмата', 'пощенска чанта', 'Вече нищо няма да пада от клюна. Време е да сложиш значка на чантата.']
      ],
      finish: ['Коя значка', ['Крило', 'Слънце', 'Перце'], 'Пощата пристигна!', 'Последното писмо е за теб. Вътре има перце и бележка „Благодаря! Щях да ти го кажа лично, но вече съм в Африка.“']
    },
    {
      slug: 'shapki', title: 'Шапки за рогати', color: '#ecc8fa', earlySale: true,
      mission: 'Вятърът отвя шапката на еленчето Рошко. Отвори шапкарница и му направи нова с два отвора и помпон.',
      extra: 'куки за плетене',
      steps: [
        ['Шареното кълбо', 'прежда', 'Не изпускай кълбото от поглед. Кметът също го е забелязал.'],
        ['Първите поръчки', 'плетена шапка', 'Има поръчка и от един охлюв. Иска шапка и за къщата си.'],
        ['Дребни покупки', 'копчета', 'Копчетата са преброени. Едно вече се опитва да се изтърколи.'],
        ['Студени уши', 'лента за уши', 'Зайо пита дали цената зависи от дължината на ушите.'],
        ['Място за рогата', 'плат за шапката на Рошко', 'Двата рога минаха през дупките от първия път. А сега избери помпон!']
      ],
      finish: ['Кой помпон', ['Лилав', 'Син', 'Зелен'], 'Шапката е готова!', 'Рошко клати глава от радост. Помпонът танцува между рогата. Две врабчета вече питат свободна ли е люлката.']
    },
    {
      slug: 'gradina', title: 'Градина на колела', color: '#cde99b',
      mission: 'Отгледай цветя за пролетния пазар. С парите купи количка и ѝ избери табелка.',
      extra: 'лопатка',
      steps: [
        ['Един джоб пролет', 'семена', 'На пакетчето пише „Посей и чакай“. Мърчо се зае с втората част.'],
        ['Дом за семената', 'саксии и пръст', 'Семената са засети. Кметът провери дали растат, като ги изрови. Засадихте ги пак.'],
        ['Дъжд назаем', 'лейка', 'След няколко слънчеви седмици пазарът ухае на цветя.'],
        ['Цветният пазар', 'саксия с цветя', 'Една пчела иска да плати в мед. Обеща да го донесе в четвъртък.'],
        ['Време за разходка', 'количка', 'Саксиите вече са на колела. Само надпис липсва.']
      ],
      finish: ['Коя табелка', ['„Цъфтим“', '„Бръм“', '„Пъстър път“'], 'Градината потегли!', 'Цветята за пръв път виждат града. Слънчогледът настоява да седне до прозореца.']
    },
    {
      slug: 'senki', title: 'Театър за сенки', color: '#c8d0ff', earlySale: true,
      mission: 'Тази вечер сенките играят пиеса. Продай билети и събери пари за лампа и цветен филтър.',
      extra: 'щипки',
      steps: [
        ['Вдигаме завесата', 'бял чаршаф', 'На чаршафа има две дупки. Някой го е ползвал за костюм на призрак.'],
        ['На касата', 'билет', 'Мърчо запази първия ред. Сянката му ще участва в представлението.'],
        ['Зад кулисите', 'картон за декорите', 'От картона изрязахте дворец с тайна врата. Толкова тайна, че вече я търсите.'],
        ['Преди началото', 'програма за пиесата', 'В списъка с актьорите има сянка на слон. Никой не е виждал слона.'],
        ['Още малко светлина', 'лампа', 'Лампата светна и слонът се появи. Мърчо си е сложил чорап на носа!']
      ],
      finish: ['Кой филтър', ['Жълт', 'Син', 'Розов'], 'Бурни аплодисменти!', 'Публиката стана на крака. Мърчо се поклони, а сянката му остана на сцената за още един номер.']
    }
  ];
  const pairs = ['Мечо и Зайо', 'Пинго и Рошко', 'Видра и Бобър', 'Лиса и Вълчо', 'Таралежко и Жабка', 'Бухал и Сврака'];
  const coins = n => n === 1 ? '1 жълтица' : n + ' жълтици';

  // Index only playable ledgers. Every intermediate purse and every offered
  // answer must fit within the selected range, with money left for the finale.
  const lists = new Map();
  function ledgers(limit, earlySale) {
    const key = limit + (earlySale ? 1 : 0);
    if (lists.has(key)) return lists.get(key);
    const rows = [];
    const size = limit / 10;
    for (let start = 8*size; start <= limit; start++)
    for (let a = 2*size; a <= 3*size; a++)
    for (let b = size; b <= 2*size; b++)
    for (let c = size; c <= 3*size; c++)
    for (let d = size; d <= 2*size; d++) {
      const second = earlySale ? 2*b : -b;
      const afterTwo = start - a + second;
      const afterThree = afterTwo - c;
      const afterFour = afterThree + 2*d;
      if (afterTwo > limit || afterThree < 2 || afterFour > limit) continue;
      for (let left = 2; left <= Math.min(3*size+1, afterFour-2*size); left++) {
        rows.push([start,-a,second,-c,2*d,left-afterFour]);
      }
    }
    lists.set(key, rows);
    return rows;
  }

  function build(stall, limit, number) {
    const rows = ledgers(limit, stall.earlySale);
    const [opening, ...changes] = rows[number-1];
    const balance = [opening];
    const amounts = [];
    // Rotate the answer positions independently from the amounts.
    let state = (number + 131 * stalls.indexOf(stall) + limit) * 7919;
    function random(n) {
      state = (state * 16807) % 2147483647;
      return Math.floor((state/2147483647) * n);
    }
    const firstPair = number % pairs.length;
    const secondPair = (firstPair + 1 + Math.floor(number / pairs.length) % (pairs.length-1)) % pairs.length;

    function answers(value, required) {
      const pool = [];
      for (let i=Math.max(1,value-3); i<=Math.min(limit,value+3); i++) {
        if (i !== value) pool.push(i);
      }
      const wrong = required && required !== value ? required : pool[random(pool.length)];
      pool.splice(pool.indexOf(wrong),1);
      const values = [wrong, pool[random(pool.length)]];
      const index = random(3);
      values.splice(index,0,value);
      return {values,index};
    }

    const tasks = changes.map((delta,i) => {
      const [title, item, joke] = stall.steps[i];
      const before = balance[i];
      const after = before + delta;
      balance.push(after);
      const cost = Math.abs(delta);
      let prompt, hint, offered;
      let expression = before + (delta > 0 ? ' + ' : ' − ') + cost;
      if (i === 0 && limit === 20) {
        const extra = 1 + number % 2;
        prompt = 'Купуваш ' + item + ' за ' + coins(cost-extra) + ' и ' + stall.extra + ' за ' + coins(extra) + '. Колко ти остават?';
        hint = 'Събери двете цени. Извади сбора от ' + before + '.';
        expression = before + ' − ' + (cost-extra) + ' − ' + extra;
      } else if (delta > 0) {
        const customers = pairs[i === 1 ? firstPair : secondPair];
        const unit = item === 'билет' ? 'един' : 'една';
        prompt = customers + ' купуват по ' + unit + ' ' + item + ' за ' + coins(cost/2) + '. Колко имаш след продажбата?';
        expression = before + ' + ' + cost/2 + ' + ' + cost/2;
        hint = 'Двама клиенти плащат по ' + cost/2 + '. Добави и двете суми към парите в кесията.';
      } else if (i === 2) {
        offered = after + (number % 3) - 1;
        prompt = 'Купуваш ' + item + ' за ' + coins(cost) + '. Даваш всички пари от кесията. Г-н Мошеников връща ' + offered + '. Колко трябва да ти върне?';
        hint = 'Провери, като извадиш ' + cost + ' от ' + before + '.';
      } else {
        const price = item.includes(' и ') ? ' за общо ' : ' за ';
        prompt = 'Купуваш ' + item + price + coins(cost) + '. Колко ти остават?';
        hint = 'Започни от ' + before + ' и преброй ' + cost + ' назад.';
      }
      const {values,index} = answers(after,offered);
      amounts.push(values);
      const result = expression + ' = ' + coins(after) + '. ';
      const audit = i !== 2 ? '' : offered === after ? 'Рестото е точно! ' :
        offered > after ? 'Върна му една излишна жълтица. ' : 'Получи си липсващата жълтица. ';
      return [title,prompt,values.map(coins),index,hint,result + audit + joke];
    });
    const [question,products,ending,joke] = stall.finish;
    const {values,index} = answers(balance.at(-1));
    const finale = ['Последната покупка', question + ' можеш да купиш с точно останалите пари?',
      products.map((name,i) => name + ' за ' + values[i]), index,
      'Погледни в кесията. Избери цената, която съвпада със сумата в нея.', ending,joke];
    return {stall, limit, number, balance, changes, amounts, tasks, finale, prices:values};
  }
  return {stalls, coins, build, ledgers};
})();
