/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { videoPage } from './videoUrl.ts';

test('lesson videos open in their host player; anything else is refused', () => {
  assert.equal(
    videoPage({ type: 'embed', embed: 'https://iframe.mediadelivery.net/embed/1/abc' }),
    'https://iframe.mediadelivery.net/embed/1/abc',
  );
  assert.equal(
    videoPage({ type: 'vdocipher', otp: 'o 1', playbackInfo: 'p' }),
    'https://player.vdocipher.com/v2/?otp=o%201&playbackInfo=p',
  );
  assert.equal(videoPage({ type: 'embed', embed: 'http://evil.example' }), null);
  assert.equal(videoPage(null), null);
});
