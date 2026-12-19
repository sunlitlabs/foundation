// Run: node tests/fixtures/relative-time.test.js  (exit 1 and a list of mismatches if JS and PHP disagree)
const fixture = require('./relative-time.json');
const { relative } = require('../../resources/assets/foundation-time.js');

const bad = fixture.cases.filter((c) => relative(c.when, fixture.now) !== c.expected);
bad.forEach((c) => console.error(`${c.when} (${c.seconds_ago}s ago): got "${relative(c.when, fixture.now)}", want "${c.expected}"`));
console.log(`${fixture.cases.length - bad.length}/${fixture.cases.length} match`);
process.exit(bad.length ? 1 : 0);
