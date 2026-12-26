/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { en, getLanguage, missing, setLanguage, t } from '../i18n/en.ts';
import { kn } from '../i18n/kn.ts';

test('Kannada covers the core screens; anything missing falls back to English', () => {
  // The screens every student meets first are fully in Kannada.
  const gaps = missing(kn);
  for (const core of ['common.', 'signIn.', 'verify.', 'onboarding.', 'tabs.', 'mastery.', 'practise.', 'oops.', 'countdown.']) {
    assert.deepEqual(
      gaps.filter((g) => g.startsWith(core)),
      [],
      core,
    );
  }
  setLanguage('kn');
  assert.equal(getLanguage(), 'kn');
  assert.equal(t.tabs.today, 'ಇಂದು');
  assert.equal(t.onboarding.stepOf(1, 4), '4ರಲ್ಲಿ 1ನೇ ಹಂತ');
  assert.equal(t.app.name, en.app.name); // not translated: English
  assert.deepEqual(Object.keys(t.onboarding.exam), ['neet', 'jee', 'both']);
  assert.equal(t.signIn.slides.length, en.signIn.slides.length);
  setLanguage('xx'); // unknown: English
  assert.equal(getLanguage(), 'en');
  assert.equal(t.tabs.today, 'Today');
  // HQ-added languages arrive as a dictionary at run time.
  setLanguage('te', { tabs: { today: 'ఈరోజు' } });
  assert.equal(t.tabs.today, 'ఈరోజు');
  assert.equal(t.tabs.learn, 'Learn');
  setLanguage('en');
});
