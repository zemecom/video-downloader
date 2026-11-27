const player =
  typeof document !== 'undefined' ? document.querySelector('.player') : null;
const playerShellNode =
  typeof document !== 'undefined'
    ? document.querySelector('.player-shell')
    : null;
const filePathNode =
  typeof document !== 'undefined' ? document.querySelector('.file-path') : null;
const statusNode =
  typeof document !== 'undefined' ? document.querySelector('.status') : null;
const playButton =
  typeof document !== 'undefined' ? document.querySelector('.play-action') : null;
const openButton =
  typeof document !== 'undefined' ? document.querySelector('.open-action') : null;
const revealButton =
  typeof document !== 'undefined' ? document.querySelector('.reveal-action') : null;
const seekHudNode =
  typeof document !== 'undefined' ? document.querySelector('.seek-hud') : null;
const seekHudIconNode =
  typeof document !== 'undefined' ? document.querySelector('.seek-hud-icon') : null;
const seekHudTextNode =
  typeof document !== 'undefined' ? document.querySelector('.seek-hud-text') : null;

let previewUrl = null;
let recentDownloadId = null;
let originTabId = null;
let seekHudTimer = null;
let seekHudHideTimer = null;
let mouseInactivityTimer = null;

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
  initPreview();

  playButton?.addEventListener('click', async () => {
    await attemptPlayback(true);
  });

  openButton?.addEventListener('click', async () => {
    await runRecentAction(
      'ytd:open-recent-download',
      'Открываю файл...',
      'Не удалось открыть файл.'
    );
  });

  revealButton?.addEventListener('click', async () => {
    await runRecentAction(
      'ytd:reveal-recent-download',
      'Показываю в Finder...',
      'Не удалось показать файл.'
    );
  });

  player?.addEventListener('play', () => {
    void pauseOriginVideo();
    playButton?.classList.add('button-hidden');
    if (statusNode) {
      statusNode.textContent = '';
    }
    player?.blur();
    resetMouseInactivity();
  });

  player?.addEventListener('pause', () => {
    if (mouseInactivityTimer) {
      clearTimeout(mouseInactivityTimer);
    }
    playerShellNode?.classList.remove('hide-cursor');
  });

  player?.addEventListener('click', () => {
    player?.blur();
  });

  playerShellNode?.addEventListener('pointermove', resetMouseInactivity);
  playerShellNode?.addEventListener('pointerdown', resetMouseInactivity);
  playerShellNode?.addEventListener('mouseleave', () => {
    if (mouseInactivityTimer) {
      clearTimeout(mouseInactivityTimer);
    }
    playerShellNode?.classList.remove('hide-cursor');
    player?.blur();
  });

  player?.addEventListener('error', () => {
    playButton?.classList.add('button-hidden');
    if (statusNode) {
      statusNode.textContent =
        'Браузер не смог воспроизвести файл. Можно открыть его отдельным приложением.';
    }
  });

  window.addEventListener(
    'keydown',
    (event) => {
      handlePreviewKeydown(event, {
        player,
        isFullscreen: Boolean(document.fullscreenElement),
        requestFullscreen: () => {
          void player?.requestFullscreen?.().catch(() => {});
        },
        exitFullscreen: () => {
          void document.exitFullscreen?.().catch(() => {});
        },
        onPlayToggle: () => {
          if (!player) return;
          if (player.paused) {
            void attemptPlayback(true);
          } else {
            player.pause();
          }
        },
        onSeek: (seconds) => {
          showSeekHud(seconds);
        },
      });
    },
    { capture: true }
  );

  setupMediaSession();
}

async function initPreview() {
  const previewId =
    new URL(globalThis.location.href).searchParams.get('id') || '';
  if (previewId === '') {
    renderFatalError('Не удалось найти данные для просмотра.');
    return;
  }

  const storageKey = `preview:${previewId}`;
  const result = await chrome.storage.session.get(storageKey);
  await chrome.storage.session.remove(storageKey);

  const payload = result?.[storageKey];
  if (
    !payload ||
    typeof payload.previewUrl !== 'string' ||
    payload.previewUrl === ''
  ) {
    renderFatalError('Ссылка для просмотра больше недоступна.');
    return;
  }

  previewUrl = payload.previewUrl;
  recentDownloadId =
    typeof payload.recentDownloadId === 'string'
      ? payload.recentDownloadId
      : '';
  originTabId = Number.isInteger(payload.originTabId)
    ? payload.originTabId
    : null;
  const startTime = Number.isFinite(payload.startTime) && payload.startTime > 0
    ? payload.startTime
    : 0;

  renderFilePath(resolveFilePath(payload));
  void hydrateFilePath();
  openButton.disabled = recentDownloadId === '';
  revealButton.disabled = recentDownloadId === '';

  player.src =
    startTime > 0 ? `${previewUrl}#t=${startTime}` : previewUrl;

  if (startTime > 0) {
    let applied = false;
    const applyStartTime = () => {
      if (applied) {
        return;
      }
      try {
        if (!Number.isFinite(player.duration) || player.duration <= 0 || startTime < player.duration) {
          player.currentTime = startTime;
          applied = true;
        }
      } catch {
        // ignore
      }
    };

    player.addEventListener('loadedmetadata', applyStartTime, { once: true });
    player.addEventListener('canplay', applyStartTime, { once: true });

    const waitForMetadata = new Promise((resolve) => {
      player.addEventListener('loadedmetadata', () => resolve(), { once: true });
      setTimeout(resolve, 600);
    });

    player.load();
    await waitForMetadata;
    applyStartTime();
    await attemptPlayback(false);
  } else {
    player.load();
    await attemptPlayback(false);
  }
}

async function attemptPlayback(fromUserGesture) {
  if (typeof previewUrl !== 'string' || previewUrl === '') {
    return;
  }

  playButton.classList.add('button-hidden');
  statusNode.textContent = fromUserGesture
    ? 'Запускаю видео...'
    : 'Открываю видео...';

  try {
    await player.play();
    if (player.muted) {
      statusNode.textContent =
        'Видео запущено без звука. Звук можно включить в плеере.';
    }
  } catch {
    if (!fromUserGesture) {
      try {
        player.muted = true;
        await player.play();
        statusNode.textContent =
          'Видео запущено без звука. Звук можно включить в плеере.';
        return;
      } catch {
        player.muted = false;
      }
    }

    playButton.classList.remove('button-hidden');
    player.muted = false;
    statusNode.textContent = fromUserGesture
      ? 'Браузер не смог начать воспроизведение.'
      : 'Нажми "Воспроизвести", если браузер заблокировал автозапуск.';
  }
}

async function runRecentAction(type, pendingMessage, fallbackErrorMessage) {
  if (typeof recentDownloadId !== 'string' || recentDownloadId === '') {
    statusNode.textContent =
      'Файл больше недоступен в списке recent downloads.';
    return;
  }

  statusNode.textContent = pendingMessage;
  const response = await sendRuntimeMessage({
    type,
    entryId: recentDownloadId,
  });

  statusNode.textContent = response?.ok
    ? ''
    : response?.errorMessage || fallbackErrorMessage;
}

async function pauseOriginVideo() {
  if (!Number.isInteger(originTabId)) {
    return;
  }

  await sendRuntimeMessage({
    type: 'ytd:pause-origin-video',
    originTabId,
  });
}

function renderFatalError(message) {
  renderFilePath('');
  statusNode.textContent = message;
  player.removeAttribute('src');
  player.load();
  playButton.classList.add('button-hidden');
  openButton.disabled = true;
  revealButton.disabled = true;
}

function renderFilePath(filePath) {
  const normalizedPath = typeof filePath === 'string' ? filePath : '';
  filePathNode.textContent = normalizedPath;
  filePathNode.title = normalizedPath;
  filePathNode.hidden = normalizedPath === '';
}

async function hydrateFilePath() {
  if (
    !filePathNode.hidden ||
    typeof recentDownloadId !== 'string' ||
    recentDownloadId === ''
  ) {
    return;
  }

  const response = await sendRuntimeMessage({
    type: 'ytd:get-recent-download-path',
    entryId: recentDownloadId,
  });

  renderFilePath(resolveFilePath(response?.payload));
}

function resolveFilePath(payload) {
  if (typeof payload?.filePath === 'string' && payload.filePath !== '') {
    return payload.filePath;
  }

  if (typeof payload?.outputPath === 'string' && payload.outputPath !== '') {
    return payload.outputPath;
  }

  if (typeof payload?.path === 'string' && payload.path !== '') {
    return payload.path;
  }

  return '';
}

function sendRuntimeMessage(message) {
  return new Promise((resolve) => {
    chrome.runtime.sendMessage(message, (response) => {
      const error = chrome.runtime.lastError;
      if (error) {
        resolve({
          ok: false,
          errorMessage: error.message,
        });
        return;
      }

      resolve(response);
    });
  });
}

function resetMouseInactivity() {
  if (!playerShellNode) {
    return;
  }
  playerShellNode.classList.remove('hide-cursor');
  if (mouseInactivityTimer) {
    clearTimeout(mouseInactivityTimer);
  }
  if (player && !player.paused) {
    mouseInactivityTimer = setTimeout(() => {
      if (player && !player.paused) {
        playerShellNode.classList.add('hide-cursor');
        player.blur();
      }
    }, 2500);
  }
}

function calculateSeekTarget(currentTime, duration, offsetSeconds) {
  if (!Number.isFinite(duration) || duration <= 0) {
    return null;
  }
  const current =
    Number.isFinite(currentTime) && currentTime >= 0 ? currentTime : 0;
  return Math.max(0, Math.min(duration, current + offsetSeconds));
}

function seekBy(seconds) {
  if (!player) {
    return;
  }
  const targetTime = calculateSeekTarget(
    player.currentTime,
    player.duration,
    seconds
  );
  if (targetTime !== null) {
    player.currentTime = targetTime;
    showSeekHud(seconds);
    player.blur();
    resetMouseInactivity();
  }
}

function showSeekHud(seconds) {
  if (!seekHudNode || !seekHudIconNode || !seekHudTextNode) {
    return;
  }
  const isBackward = seconds < 0;
  seekHudIconNode.textContent = isBackward ? '«' : '»';
  seekHudTextNode.textContent = `${isBackward ? '-' : '+'}${Math.abs(seconds)} сек`;

  if (seekHudTimer) {
    clearTimeout(seekHudTimer);
  }
  if (seekHudHideTimer) {
    clearTimeout(seekHudHideTimer);
  }

  seekHudNode.hidden = false;
  void seekHudNode.offsetWidth;
  seekHudNode.classList.add('visible');

  seekHudTimer = setTimeout(() => {
    seekHudNode.classList.remove('visible');
    seekHudHideTimer = setTimeout(() => {
      if (!seekHudNode.classList.contains('visible')) {
        seekHudNode.hidden = true;
      }
    }, 180);
  }, 600);
}

function setupMediaSession() {
  if (typeof navigator === 'undefined' || !('mediaSession' in navigator)) {
    return;
  }

  try {
    navigator.mediaSession.setActionHandler('seekbackward', (details) => {
      const offset = -(details?.seekOffset || 5);
      seekBy(offset);
    });
    navigator.mediaSession.setActionHandler('seekforward', (details) => {
      const offset = details?.seekOffset || 5;
      seekBy(offset);
    });
  } catch {
    // Ignore unsupported action handler errors
  }
}

function handlePreviewKeydown(event, options = {}) {
  if (
    !event ||
    event.defaultPrevented ||
    event.altKey ||
    event.ctrlKey ||
    event.metaKey
  ) {
    return false;
  }

  const target = event.target;
  const activeTag = target?.tagName;
  if (
    activeTag === 'INPUT' ||
    activeTag === 'TEXTAREA' ||
    Boolean(target?.isContentEditable)
  ) {
    return false;
  }

  const {
    player: targetPlayer,
    isFullscreen = false,
    requestFullscreen,
    exitFullscreen,
    onPlayToggle,
    onSeek,
  } = options;

  const code = event.code;
  const key = event.key;

  if (
    code === 'ArrowLeft' ||
    key === 'ArrowLeft' ||
    code === 'KeyJ' ||
    key === 'j' ||
    key === 'J'
  ) {
    if (typeof event.preventDefault === 'function') {
      event.preventDefault();
    }
    const targetTime = calculateSeekTarget(
      targetPlayer?.currentTime,
      targetPlayer?.duration,
      -5
    );
    if (targetTime !== null && targetPlayer) {
      targetPlayer.currentTime = targetTime;
      onSeek?.(-5);
      targetPlayer.blur?.();
    }
    return true;
  }

  if (
    code === 'ArrowRight' ||
    key === 'ArrowRight' ||
    code === 'KeyL' ||
    key === 'l' ||
    key === 'L'
  ) {
    if (typeof event.preventDefault === 'function') {
      event.preventDefault();
    }
    const targetTime = calculateSeekTarget(
      targetPlayer?.currentTime,
      targetPlayer?.duration,
      5
    );
    if (targetTime !== null && targetPlayer) {
      targetPlayer.currentTime = targetTime;
      onSeek?.(5);
      targetPlayer.blur?.();
    }
    return true;
  }

  if (
    code === 'Space' ||
    key === ' ' ||
    code === 'KeyK' ||
    key === 'k' ||
    key === 'K'
  ) {
    if (typeof event.preventDefault === 'function') {
      event.preventDefault();
    }
    if (typeof onPlayToggle === 'function') {
      onPlayToggle();
    } else if (targetPlayer) {
      if (targetPlayer.paused) {
        targetPlayer.play?.();
      } else {
        targetPlayer.pause?.();
      }
    }
    targetPlayer?.blur?.();
    return true;
  }

  if (code === 'KeyM' || key === 'm' || key === 'M') {
    if (typeof event.preventDefault === 'function') {
      event.preventDefault();
    }
    if (targetPlayer) {
      targetPlayer.muted = !targetPlayer.muted;
      targetPlayer.blur?.();
    }
    return true;
  }

  if (code === 'KeyF' || key === 'f' || key === 'F') {
    if (typeof event.preventDefault === 'function') {
      event.preventDefault();
    }
    if (!isFullscreen) {
      requestFullscreen?.();
    } else {
      exitFullscreen?.();
    }
    targetPlayer?.blur?.();
    return true;
  }

  return false;
}

const previewSeekApi = {
  calculateSeekTarget,
  handlePreviewKeydown,
};

if (typeof globalThis !== 'undefined') {
  globalThis.YtdPreviewSeek = previewSeekApi;
}
