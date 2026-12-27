(() => {
  const page = document.body;
  const preference = document.getElementById('event-theme-motion');
  const media = matchMedia('(prefers-reduced-motion: reduce)');
  const form = document.getElementById('event-theme-form');
  const preview = document.getElementById('event-theme-preview');
  const savedTheme = ['eventTheme', 'eventDecor', 'eventIntensity', 'eventMotion']
    .map(key => [key, page.dataset[key]]);
  let paused = false;
  try { paused = localStorage.getItem('legacy.eventMotionPaused') === '1'; } catch {}

  let snow;
  let context;
  let flakes = [];
  let frame = 0;
  let previous = 0;
  let width = 0;
  let height = 0;
  let previewing = false;

  const frameThemes = {
    christmas: [
      ['ice', 'banner-ice', '.portal-hero', 'full-ridge'],
      ['pine', 'banner-pine', '.portal-hero, .rooms-hero', 'corner'],
      ['ice', 'ice', '.rooms-hero, #event-theme-form', 'ridge'],
      ['ice', 'ice', '.portal-cell[data-portal-block="signups"], .rooms-index-filters, .portal-cell[data-portal-block="official"]', 'ridge'],
      ['pine', 'pine', '.portal-cell[data-portal-block="actualites"]', 'above-corner'],
      ['garland', 'garland', '.portal-cell[data-portal-block="official"]', 'hanging'],
      ['pine', 'bauble', '.portal-cell[data-portal-block="events"]', 'hanging'],
      ['gifts', 'gifts', '.portal-cell[data-portal-block="recrutement"], .site-footer', 'sill'],
      ['lantern', 'lantern', '.portal-cell[data-portal-block="stats"], .site-footer', 'hanging'],
    ],
  };
  let frames = [];
  let frameLayout = 0;
  const frameObserver = new ResizeObserver(queueFrameLayout);

  function queueFrameLayout() {
    if (frameLayout || !frames.length) return;
    frameLayout = requestAnimationFrame(() => {
      frameLayout = 0;
      const occupied = [...page.querySelectorAll('.topbar :is(a, button, summary), main :is(h1, h2, h3, a, button, label, input, select, textarea, .portal-hero-emblem, .portal-hero-intro), .site-footer :is(a, button)')]
        .filter(element => !element.closest('details:not([open]) .legacy-menu-panel'))
        .map(element => element.getBoundingClientRect())
        .filter(rect => rect.width && rect.height);
      const canvasWidth = document.documentElement.clientWidth;
      const geometry = frames.map(({ anchor, layer, ornament }) => ({
        edge: anchor.getBoundingClientRect(),
        origin: layer.getBoundingClientRect(),
        width: ornament.offsetWidth,
        height: ornament.offsetHeight,
      }));
      frames.forEach(({ ornament, placement }, index) => {
        if (placement === 'full-ridge') return;

        const { edge, origin, width, height } = geometry[index];
        const maxLeft = Math.min(edge.right - width, canvasWidth - width);
        const minLeft = Math.max(edge.left, 0);
        const slots = Array.from({ length: 25 }, (_, step) => step / 24)
          .map(step => maxLeft - (maxLeft - minLeft) * step);
        const levels = {
          ridge: [edge.top - height * .64, edge.top - height * .76, edge.top - height * .88],
          corner: [edge.top - height * .14, edge.top - height * .35, edge.top + 6],
          'above-corner': [edge.top - height + 2],
          hanging: [edge.top - 3, edge.top - height * .48, edge.top - height * .75],
          sill: [edge.bottom - height + 2, edge.bottom - height * .65, edge.bottom - height * .34, edge.bottom + 1],
        }[placement];
        const candidates = levels.flatMap(top => slots.map(left => ({
          left, right: left + width, top, bottom: top + height,
        })));
        const score = box => occupied.filter(rect =>
          rect.left < box.right + 3 && rect.right > box.left - 3
          && rect.top < box.bottom + 3 && rect.bottom > box.top - 3
        ).length;
        let best = candidates[0];
        let least = score(best);
        for (const box of candidates) {
          if (least === 0) break;
          const collisions = score(box);
          if (collisions < least) {
            best = box;
            least = collisions;
          }
        }
        occupied.push(best);
        ornament.style.left = (best.left - origin.left) + 'px';
        ornament.style.top = (best.top - origin.top) + 'px';
      });
    });
  }

  function updateFrames() {
    frameObserver.disconnect();
    for (const { layer } of frames) layer.remove();
    frames = [];
    const rules = frameThemes[page.dataset.eventTheme];
    if (!rules) return;

    const enabled = page.dataset.eventDecor?.split(' ') ?? [];
    for (const [setting, art, selectors, placement] of rules) {
      if (!enabled.includes(setting)) continue;
      const match = selectors.split(', ').map(selector => document.querySelector(selector)).find(Boolean);
      if (!match) continue;
      const anchor = match.querySelector(':scope > .portal-block') ?? match;
      const host = anchor.closest('.event-frame-shell') ?? anchor;
      const layer = document.createElement('span');
      layer.className = 'christmas-frame-layer';
      layer.setAttribute('aria-hidden', 'true');
      const ornament = document.createElement('span');
      ornament.className = 'christmas-frame-decoration christmas-' + art;
      layer.append(ornament);
      host.append(layer);
      frames.push({ anchor, layer, ornament, placement });
      frameObserver.observe(anchor);
    }
    const main = page.querySelector('main');
    if (main) frameObserver.observe(main);
    frameObserver.observe(document.documentElement);
    queueFrameLayout();
  }


  function resetFlake(flake, initial = false) {
    flake.radius = .55 + Math.random() ** 2 * 2.15;
    flake.x = Math.random() * width;
    flake.y = initial ? Math.random() * height : -4;
    flake.speed = 16 + Math.random() * 37 + flake.radius * 8;
    flake.phase = Math.random() * Math.PI * 2;
    flake.drift = 5 + Math.random() * 13;
    flake.opacity = .18 + Math.random() * .52;
    return flake;
  }

  function resize() {
    if (!snow) return;
    width = snow.clientWidth;
    height = snow.clientHeight;
    const scale = Math.min(devicePixelRatio || 1, 1.5);
    snow.width = Math.max(1, Math.round(width * scale));
    snow.height = Math.max(1, Math.round(height * scale));
    context.setTransform(scale, 0, 0, scale, 0, 0);
    const density = { light: 42, normal: 85, strong: 145 }[page.dataset.eventIntensity] ?? 85;
    const count = Math.round(density * Math.min(1, Math.max(.45, width / 1000)));
    flakes = Array.from({ length: count }, () => resetFlake({}, true));
  }

  function draw(now) {
    const elapsed = previous ? Math.min((now - previous) / 1000, .04) : 0;
    previous = now;
    context.clearRect(0, 0, width, height);
    context.fillStyle = '#fbf7ff';
    for (const flake of flakes) {
      flake.phase += elapsed;
      flake.x += (4 + Math.sin(flake.phase) * flake.drift) * elapsed;
      flake.y += flake.speed * elapsed;
      if (flake.y > height + 4) resetFlake(flake);
      if (flake.x > width + 4) flake.x = -4;
      if (flake.x < -4) flake.x = width + 4;
      context.globalAlpha = flake.opacity;
      context.beginPath();
      context.arc(flake.x, flake.y, flake.radius, 0, Math.PI * 2);
      context.fill();
    }
    frame = requestAnimationFrame(draw);
  }

  function stop() {
    cancelAnimationFrame(frame);
    frame = 0;
    previous = 0;
    snow?.remove();
    snow = undefined;
    context = undefined;
  }

  function update() {
    const active = Boolean(page.dataset.eventTheme);
    page.toggleAttribute('data-event-paused', paused || media.matches || document.hidden);
    if (preference) {
      preference.hidden = !active || page.dataset.eventMotion !== '1' || media.matches;
      preference.setAttribute('aria-pressed', String(paused));
    }
    const render = active && !page.hasAttribute('data-event-paused')
      && page.dataset.eventMotion === '1' && page.dataset.eventDecor?.split(' ').includes('snow');
    if (!render) {
      stop();
      return;
    }
    if (!snow) {
      const canvas = document.createElement('canvas');
      const drawing = canvas.getContext('2d');
      if (!drawing) return;
      canvas.className = 'event-theme-snow';
      canvas.setAttribute('aria-hidden', 'true');
      page.append(canvas);
      snow = canvas;
      context = drawing;
      resize();
      frame = requestAnimationFrame(draw);
    }
  }

  function applyPreview() {
    if (!previewing) {
      for (const [key, value] of savedTheme) {
        if (value === undefined) delete page.dataset[key];
        else page.dataset[key] = value;
      }
    } else {
      const settings = new FormData(form);
      page.dataset.eventTheme = settings.get('theme');
      page.dataset.eventDecor = settings.getAll('decorations[]').join(' ');
      page.dataset.eventIntensity = settings.get('intensity');
      page.dataset.eventMotion = settings.has('motion') ? '1' : '0';
    }
    stop();
    updateFrames();
    update();
  }

  preference?.addEventListener('click', () => {
    paused = !paused;
    try { localStorage.setItem('legacy.eventMotionPaused', paused ? '1' : '0'); } catch {}
    update();
  });
  if (form && preview) {
    form.addEventListener('change', () => {
      for (const options of form.querySelectorAll('[data-theme-options]')) {
        options.hidden = options.dataset.themeOptions !== form.elements.theme.value;
        for (const checkbox of options.querySelectorAll('input')) checkbox.disabled = options.hidden;
      }
      if (previewing) applyPreview();
    });
    preview.addEventListener('click', () => {
      previewing = !previewing;
      preview.setAttribute('aria-pressed', String(previewing));
      preview.textContent = previewing ? 'Quitter l’aperçu' : 'Prévisualiser sur cette page';
      applyPreview();
    });
  }
  media.addEventListener('change', update);
  document.addEventListener('visibilitychange', update);
  addEventListener('resize', resize, { passive: true });
  updateFrames();
  update();
})();
