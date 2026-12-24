<?php

// Every problem that is proven by a test and not fixed yet. A PHP test marks it with knownIssue('N…'),
// a JS one the same way or in tests/js/guards/_known.js.
// When a fix lands, its tests turn green: remove the mark and the line here.
return [
    'N24' => 'A number too big for the database crashes the page',
    'N25' => 'A list sent where a text is expected crashes the page',
    'N32' => 'Year-on-year in Statistica misses the last day of February around a leap year',
    'N42' => 'The Statistica list hides a change that starts from zero',
    // the screens, proven in tests/browser (kit/known.js)
    'N55' => 'Pale texts are hard to read',
    // two people at once, proven in tests/browser/together.spec.js
    'N61' => 'A rule checked before the save is passed by two people who save in the same instant',
    'N68' => 'The days left of a subscription change at 2 or 3 at night in Cairo, not at midnight',
];
