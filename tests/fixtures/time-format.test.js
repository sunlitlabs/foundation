// Run: node tests/fixtures/time-format.test.js  (exit 1 and a list of mismatches if JS and PHP disagree)
const cases = require('./time-format.json');
const time = require('../../resources/assets/foundation-time.js');

const bad = [];
cases.forEach((c) => {
    for (const kind of ['date', 'time', 'datetime', 'title']) {
        const got = kind === 'title' ? time.title(c.at, c.zone) : time.format(c.at, kind, c.zone);
        if (got !== c[kind]) bad.push(`${c.at} ${c.zone} ${kind}: got "${got}", want "${c[kind]}"`);
    }
});
bad.forEach((line) => console.error(line));
console.log(`${cases.length} cases, ${bad.length} mismatches`);
process.exit(bad.length ? 1 : 0);
