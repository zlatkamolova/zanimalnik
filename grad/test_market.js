'use strict';
// Run every printable variation independently of the browser and the random selector.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/www/magazin/market.js', 'utf8');
const {build, stalls, ledgers} = vm.runInNewContext(source + '\nMarket;');
let total = 0;
for (const stall of stalls) {
  for (const limit of [10, 20]) {
    const rows = ledgers(limit, stall.earlySale);
    const signatures = new Set();
    const audits = new Set();
    for (let n = 1; n <= rows.length; n++) {
      const game = build(stall, limit, n);
      assert.equal(game.tasks.length, 5);
      assert.equal(game.balance.length, 6);
      let purse = game.balance[0];
      assert.ok(purse <= limit && purse > 0);
      for (const [i, task] of game.tasks.entries()) {
        const [,prompt,choices,correct] = task;
        const figures = prompt.match(/\d+/g).map(Number);
        if (i === 0 && limit === 20) {
          assert.equal(figures.length, 2);
          assert.ok(!prompt.includes('undefined'));
          purse -= figures[0] + figures[1];
        } else {
          purse += prompt.includes('купуват') ? 2 * figures[0] : -figures[0];
        }
        assert.equal(game.balance[i+1], purse);
        const numbers = choices.map(c => parseInt(c,10));
        assert.ok(numbers.every(x => Number.isInteger(x) && x >= 1 && x <= limit));
        assert.equal(new Set(numbers).size,3);
        assert.equal(numbers[correct], purse);
        if (i === 2) {
          assert.ok(numbers.includes(figures[1]));
          const difference = figures[1] - purse;
          audits.add(difference);
          assert.ok(task[5].includes(['липсващата', 'точно!', 'излишна'][difference+1]));
        }
      }
      const [, , products, correct] = game.finale;
      const prices = products.map(label => Number(label.match(/\d+$/)[0]));
      assert.ok(prices.every(x => x >= 1 && x <= limit));
      assert.equal(new Set(prices).size,3);
      assert.equal(prices[correct], purse);
      signatures.add(game.balance.join(','));
    }
    assert.equal(signatures.size, rows.length);
    assert.equal(audits.size, 3);
    total += rows.length;
    console.log(stall.slug,limit,rows.length);
  }
}
console.log('Verified',total,'ledgers');
