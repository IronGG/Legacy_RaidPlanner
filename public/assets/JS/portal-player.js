for (const player of document.querySelectorAll('[data-portal-player]')) {
  const audio = player.querySelector('audio');
  const controls = player.querySelector('.portal-player-controls');
  const button = controls.querySelector('[data-player-play]');
  const seek = controls.querySelector('[data-player-seek]');
  const volume = controls.querySelector('[data-player-volume]');
  const mute = controls.querySelector('[data-player-mute]');
  const wave = controls.querySelector('[data-player-wave]');
  const time = controls.querySelector('[data-player-time]');
  const error = controls.querySelector('[data-player-error]');
  const expand = controls.querySelector('[data-player-expand]');
  const floating = player.classList.contains('portal-player-floating');
  const persistent = !player.hasAttribute('data-preview');
  const storageKey = 'legacy.portal.audio';
  let saved = null;
  const soundKey = 'legacy.portal.sound';
  try {
    if (persistent) saved = JSON.parse(sessionStorage.getItem(storageKey));
    const sound = JSON.parse(sessionStorage.getItem(soundKey));
    if (Number.isFinite(sound?.volume)) audio.volume = Math.max(0, Math.min(1, sound.volume));
    audio.muted = sound?.muted === true;
  } catch {
    // Storage can be disabled by the browser.
  }
  if (floating) {
    player.hidden = false;
  }
  const source = audio.getAttribute('src');
  const resume = saved?.source === source ? saved : null;
  let hasPlayed = Boolean(resume);

  function remember() {
    if (!persistent || !hasPlayed) return;
    try {
      sessionStorage.setItem(storageKey, JSON.stringify({
        source,
        position: audio.readyState === 0 ? (resume?.position ?? 0) : audio.currentTime,
        playing: !audio.paused && !audio.ended,
      }));
    } catch {
      // Playback still works without storage.
    }
  }

  function formatTime(value) {
    const seconds = Math.floor(value);
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
  }

  function updatePlayer() {
    const duration = Number.isFinite(audio.duration) ? Math.ceil(audio.duration) : 0;
    seek.max = duration;
    seek.disabled = duration === 0;
    seek.value = Math.floor(audio.currentTime);
    for (const jump of controls.querySelectorAll('[data-player-jump]')) jump.disabled = duration === 0;
    time.textContent = formatTime(audio.currentTime) + (duration ? ' / ' + formatTime(audio.duration) : '');
    button.textContent = audio.paused ? '▶' : '⏸';
    button.setAttribute('aria-label', audio.paused ? 'Lire la musique' : 'Mettre la musique en pause');
  }

  function updateSound() {
    if (volume) volume.value = Math.round(audio.volume * 100);
    mute?.setAttribute('aria-pressed', String(audio.muted));
    if (mute) mute.textContent = audio.muted ? '🔇' : '🔊';
  }

  function saveSound() {
    updateSound();
    try {
      sessionStorage.setItem(soundKey, JSON.stringify({volume: audio.volume, muted: audio.muted}));
    } catch {
      // Controls remain usable without session storage.
    }
  }

  volume?.addEventListener('input', () => {
    audio.volume = Number(volume.value) / 100;
    audio.muted = false;
    saveSound();
  });
  mute?.addEventListener('click', () => {
    audio.muted = !audio.muted;
    saveSound();
  });
  if (wave) {
    const drawing = wave.getContext('2d');
    let context, analyser, samples, frame;
    const colors = drawing?.createLinearGradient(0, 0, wave.width, 0);
    colors?.addColorStop(0, '#8a36bb');
    colors?.addColorStop(.5, '#ed9bff');
    colors?.addColorStop(1, '#8a36bb');

    function drawWave() {
      if (!drawing) return;
      drawing.clearRect(0, 0, wave.width, wave.height);
      drawing.fillStyle = colors;
      const active = !audio.paused && context?.state === 'running';
      if (active) analyser.getFloatTimeDomainData(samples);
      const bars = 48;
      const step = Math.floor(samples?.length / bars) || 1;
      for (let i = 0; i < bars; i++) {
        const envelope = Math.sin(Math.PI * i / (bars - 1)) ** 2;
        let peak = 0;
        if (active) {
          for (let j = i * step; j < (i + 1) * step; j++) peak = Math.max(peak, Math.abs(samples[j]));
        }
        const height = active ? 2 + (wave.height - 2) * Math.min(1, Math.sqrt(peak)) * (.25 + .75 * envelope)
          : 2 + 23 * envelope * Math.abs(Math.sin(i * 2.71));
        drawing.fillRect(i * wave.width / bars, (wave.height - height) / 2, 3, height);
      }
      if (active) frame = requestAnimationFrame(drawWave);
    }

    function stopWave() {
      cancelAnimationFrame(frame);
      drawWave();
    }

    // Start the analyser on a gesture so it respects browser audio policies.
    player.addEventListener('click', startWave, {capture: true});
    function startWave() {
      if (!drawing || !window.AudioContext) return;
      if (!context) {
        context = new AudioContext();
        analyser = context.createAnalyser();
        analyser.fftSize = 1024;
        samples = new Float32Array(analyser.fftSize);
        const input = context.createMediaElementSource(audio);
        input.connect(analyser);
        analyser.connect(context.destination);
        context.addEventListener('statechange', stopWave);
      }
      context.resume().then(stopWave).catch(() => {});
    }
    audio.addEventListener('play', stopWave);
    audio.addEventListener('pause', stopWave);
    audio.addEventListener('ended', stopWave);
    drawWave();
  }
  updateSound();
  function showError() {
    error.textContent = 'Lecture audio indisponible.';
  }

  button.addEventListener('click', () => {
    if (audio.paused) {
      error.textContent = '';
      audio.play().catch(showError);
    } else {
      audio.pause();
    }
  });
  expand?.addEventListener('click', () => {
    const expanded = !player.classList.toggle('is-compact');
    expand.setAttribute('aria-expanded', String(expanded));
    expand.setAttribute('aria-label', expanded ? 'Réduire le lecteur' : 'Agrandir le lecteur');
    expand.textContent = expanded ? '↙' : '↗';
  });
  seek.addEventListener('input', () => {
    audio.currentTime = Math.min(Number(seek.value), audio.duration);
  });
  for (const jump of controls.querySelectorAll('[data-player-jump]')) {
    jump.addEventListener('click', () => {
      if (!Number.isFinite(audio.duration)) return;
      audio.currentTime = Math.max(0, Math.min(audio.duration, audio.currentTime + Number(jump.dataset.playerJump)));
    });
  }
  for (const event of ['timeupdate', 'durationchange', 'play', 'pause', 'ended']) {
    audio.addEventListener(event, updatePlayer);
  }
  audio.addEventListener('error', showError);
  audio.addEventListener('play', () => { hasPlayed = true; remember(); });
  audio.addEventListener('pause', remember);
  audio.addEventListener('ended', remember);
  window.addEventListener('pagehide', remember);
  audio.hidden = true;
  controls.hidden = false;
  if (resume?.position > 0) {
    audio.addEventListener('loadedmetadata', () => {
      if (resume.position < audio.duration) audio.currentTime = resume.position;
      updatePlayer();
    }, { once: true });
    audio.preload = 'metadata';
  }
  if (resume ? resume.playing : player.hasAttribute('data-autoplay')) {
    audio.play().catch((reason) => {
      if (reason.name !== 'NotAllowedError') {
        showError();
      }
    });
  }
}
