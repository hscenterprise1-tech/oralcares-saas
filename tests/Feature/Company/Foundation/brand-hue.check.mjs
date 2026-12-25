/*
 * Behavioural check for the brand-hue resolver, run by NavigationReachTest.php with `node`.
 */
import assert from 'node:assert/strict';
import { brandHue } from '../../../../resources/js/pages/Company/design/crmBrandHue.ts';

const NAVY = '#235496';
const TEAL = '#0B6B76';
const TEAL_LIGHT = '#0E8793';

// Cool hues land on the brand colour for their family.
assert.equal(brandHue('#2F6BE4'), NAVY); // blue
assert.equal(brandHue('#7C6FE0'), NAVY); // violet-blue
assert.equal(brandHue('#C25A8A'), TEAL); // magenta
assert.equal(brandHue('#2A9DB0'), TEAL_LIGHT); // cyan

// The brand colours are the answer already: resolving twice gives what resolving once gives. Teal 700 sits in
// the cyan band, and used to come back as Teal 600 — lighter, and 4.4:1 against white text instead of 6:1.
for (const brand of [NAVY, TEAL, TEAL_LIGHT, NAVY.toLowerCase(), TEAL.toLowerCase()]) {
  assert.equal(brandHue(brand), brand);
}

for (const source of ['#2F6BE4', '#7C6FE0', '#8B5CF6', '#C2478C', '#C25A8A', '#2A9DB0', '#3E93A3', '#4B4FD8', '#1F9CC4']) {
  assert.equal(brandHue(brandHue(source)), brandHue(source), `${source} is not stable`);
}

// Green, amber, red and orange keep their meaning, and so does a neutral grey.
for (const kept of ['#2FA96B', '#1F9D66', '#E8912D', '#E5484D', '#EF5B39', '#F59245', '#E0B21E', '#808080']) {
  assert.equal(brandHue(kept), kept);
}

// A CSS variable (the module accent) is never touched.
assert.equal(brandHue('var(--crm-accent, #235496)'), 'var(--crm-accent, #235496)');

console.log('brand hue: ok');
