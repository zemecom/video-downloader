const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const scriptSource = fs.readFileSync(
  path.join(__dirname, '..', 'extension', 'pages', 'preview', 'preview.js'),
  'utf8'
);
const sandbox = {
  globalThis: {},
};
vm.runInNewContext(scriptSource, sandbox, {
  filename: 'preview.js',
});

const { calculateSeekTarget, handlePreviewKeydown } =
  sandbox.globalThis.YtdPreviewSeek;

test('calculateSeekTarget calculates forward and backward seeking with 5s steps', () => {
  assert.equal(calculateSeekTarget(10, 100, 5), 15);
  assert.equal(calculateSeekTarget(10, 100, -5), 5);
});

test('calculateSeekTarget clamps lower boundary to 0 and upper boundary to duration', () => {
  assert.equal(calculateSeekTarget(2, 100, -5), 0);
  assert.equal(calculateSeekTarget(98, 100, 5), 100);
  assert.equal(calculateSeekTarget(0, 50, -5), 0);
  assert.equal(calculateSeekTarget(50, 50, 5), 50);
});

test('calculateSeekTarget returns null for invalid duration', () => {
  assert.equal(calculateSeekTarget(10, 0, 5), null);
  assert.equal(calculateSeekTarget(10, -10, 5), null);
  assert.equal(calculateSeekTarget(10, Number.NaN, 5), null);
  assert.equal(calculateSeekTarget(10, Number.POSITIVE_INFINITY, 5), null);
});

test('handlePreviewKeydown rewinds 5 seconds on ArrowLeft and KeyJ', () => {
  const seekEvents = [];
  let prevented = false;

  const player = {
    currentTime: 20,
    duration: 100,
  };

  const fakeEvent = {
    code: 'ArrowLeft',
    key: 'ArrowLeft',
    defaultPrevented: false,
    preventDefault: () => {
      prevented = true;
    },
  };

  const handled = handlePreviewKeydown(fakeEvent, {
    player,
    onSeek: (seconds) => seekEvents.push(seconds),
  });

  assert.equal(handled, true);
  assert.equal(prevented, true);
  assert.equal(player.currentTime, 15);
  assert.deepEqual(seekEvents, [-5]);

  // Test KeyJ
  const jEvent = {
    code: 'KeyJ',
    key: 'j',
    defaultPrevented: false,
    preventDefault: () => {},
  };
  handlePreviewKeydown(jEvent, {
    player,
    onSeek: (seconds) => seekEvents.push(seconds),
  });

  assert.equal(player.currentTime, 10);
  assert.deepEqual(seekEvents, [-5, -5]);
});

test('handlePreviewKeydown fast-forwards 5 seconds on ArrowRight and KeyL', () => {
  const seekEvents = [];
  let prevented = false;

  const player = {
    currentTime: 20,
    duration: 100,
  };

  const fakeEvent = {
    code: 'ArrowRight',
    key: 'ArrowRight',
    defaultPrevented: false,
    preventDefault: () => {
      prevented = true;
    },
  };

  const handled = handlePreviewKeydown(fakeEvent, {
    player,
    onSeek: (seconds) => seekEvents.push(seconds),
  });

  assert.equal(handled, true);
  assert.equal(prevented, true);
  assert.equal(player.currentTime, 25);
  assert.deepEqual(seekEvents, [5]);

  // Test KeyL
  const lEvent = {
    code: 'KeyL',
    key: 'l',
    defaultPrevented: false,
    preventDefault: () => {},
  };
  handlePreviewKeydown(lEvent, {
    player,
    onSeek: (seconds) => seekEvents.push(seconds),
  });

  assert.equal(player.currentTime, 30);
  assert.deepEqual(seekEvents, [5, 5]);
});

test('handlePreviewKeydown toggles playback on Space and KeyK', () => {
  let playToggled = 0;
  let prevented = false;

  const fakeEvent = {
    code: 'Space',
    key: ' ',
    defaultPrevented: false,
    preventDefault: () => {
      prevented = true;
    },
  };

  const handled = handlePreviewKeydown(fakeEvent, {
    onPlayToggle: () => {
      playToggled += 1;
    },
  });

  assert.equal(handled, true);
  assert.equal(prevented, true);
  assert.equal(playToggled, 1);

  const kEvent = {
    code: 'KeyK',
    key: 'k',
    defaultPrevented: false,
    preventDefault: () => {},
  };
  handlePreviewKeydown(kEvent, {
    onPlayToggle: () => {
      playToggled += 1;
    },
  });

  assert.equal(playToggled, 2);
});

test('handlePreviewKeydown toggles mute on KeyM', () => {
  const player = {
    muted: false,
  };
  const event = {
    code: 'KeyM',
    key: 'm',
    defaultPrevented: false,
    preventDefault: () => {},
  };

  handlePreviewKeydown(event, { player });
  assert.equal(player.muted, true);

  handlePreviewKeydown(event, { player });
  assert.equal(player.muted, false);
});

test('handlePreviewKeydown toggles fullscreen on KeyF', () => {
  let fullscreenRequested = false;
  let fullscreenExited = false;

  const event = {
    code: 'KeyF',
    key: 'f',
    defaultPrevented: false,
    preventDefault: () => {},
  };

  handlePreviewKeydown(event, {
    isFullscreen: false,
    requestFullscreen: () => {
      fullscreenRequested = true;
    },
    exitFullscreen: () => {
      fullscreenExited = true;
    },
  });
  assert.equal(fullscreenRequested, true);
  assert.equal(fullscreenExited, false);

  handlePreviewKeydown(event, {
    isFullscreen: true,
    requestFullscreen: () => {
      fullscreenRequested = true;
    },
    exitFullscreen: () => {
      fullscreenExited = true;
    },
  });
  assert.equal(fullscreenExited, true);
});

test('handlePreviewKeydown ignores events with modifier keys', () => {
  const player = {
    currentTime: 10,
    duration: 100,
  };
  let prevented = false;

  const event = {
    code: 'ArrowLeft',
    key: 'ArrowLeft',
    metaKey: true,
    defaultPrevented: false,
    preventDefault: () => {
      prevented = true;
    },
  };

  const handled = handlePreviewKeydown(event, { player });
  assert.equal(handled, false);
  assert.equal(prevented, false);
  assert.equal(player.currentTime, 10);
});

test('handlePreviewKeydown ignores events originating from input elements', () => {
  const player = {
    currentTime: 10,
    duration: 100,
  };
  let prevented = false;

  const event = {
    code: 'ArrowLeft',
    key: 'ArrowLeft',
    target: { tagName: 'INPUT' },
    defaultPrevented: false,
    preventDefault: () => {
      prevented = true;
    },
  };

  const handled = handlePreviewKeydown(event, { player });
  assert.equal(handled, false);
  assert.equal(prevented, false);
  assert.equal(player.currentTime, 10);
});
