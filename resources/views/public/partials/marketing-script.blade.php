<script>
document.addEventListener('DOMContentLoaded', () => {
(() => {
  const root = document.querySelector('.marketing-site');
  if (!root) return;
  const steps = [...root.querySelectorAll('[data-story-step]')];
  const screens = [...root.querySelectorAll('[data-story-screen]')];
  const nav = [...root.querySelectorAll('.gd-feature-nav a')];
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const parallax = [...root.querySelectorAll('[data-marketing-parallax]')];
  let pending = false;
  function update() {
    pending = false;
    for (const el of parallax) {
      const rect = el.parentElement.getBoundingClientRect();
      const limit = innerWidth <= 560 ? 8 : 16;
      const offset = motion.matches ? 0 : Math.max(-limit, Math.min(limit, (innerHeight / 2 - rect.top - rect.height / 2) * 0.035));
      el.style.setProperty('--marketing-offset', offset + 'px');
    }
    if (steps.length) {
      const target = steps.reduce((best, el) => Math.abs(el.getBoundingClientRect().top + el.offsetHeight/2 - innerHeight/2) < Math.abs(best.getBoundingClientRect().top + best.offsetHeight/2 - innerHeight/2) ? el : best);
      screens.forEach(el => el.classList.toggle('active', el.dataset.storyScreen === target.dataset.storyStep));
    }
    let current = nav[0];
    for (const link of nav) {
      const section = document.getElementById(link.hash.slice(1));
      if (section && section.getBoundingClientRect().top <= 180) current = link;
    }
    nav.forEach(link => {
      link.classList.toggle('active', link === current);
      if (link === current) link.setAttribute('aria-current', 'location');
      else link.removeAttribute('aria-current');
    });
  }
  function schedule() { if (!pending) { pending = true; requestAnimationFrame(update); } }
  addEventListener('scroll', schedule, {passive:true});
  addEventListener('resize', schedule, {passive:true});
  const headerMenus = [...root.querySelectorAll('.site-nav details')];
  document.addEventListener('click', event => {
    headerMenus.forEach(menu => { if (menu.open && !menu.contains(event.target)) menu.open = false; });
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    headerMenus.forEach(menu => {
      if (menu.open) { menu.open = false; menu.querySelector('summary')?.focus(); }
    });
  });
  matchMedia('(max-width: 1120px)').addEventListener('change', () => {
    headerMenus.forEach(menu => { menu.open = false; });
  });
  root.querySelectorAll('details').forEach(el => {
    const summary = el.querySelector('summary');
    if (!summary) return;
    const sync = () => summary.setAttribute('aria-expanded', String(el.open));
    sync(); el.addEventListener('toggle', sync);
  });
  motion.addEventListener('change', schedule);
  update();

  if (root.querySelector('.mh-hero-editorial')) {
    const clamp = (v, n) => Math.max(-n, Math.min(n, v));
    const visible = new Set();
    const layers = [...root.querySelectorAll('[data-marketing-parallax]')];
    let tilt = false, baseline = null, x = 0, y = 0, frame = 0;
    const render = () => {
      frame = 0;
      for (const el of layers) {
        if (!visible.has(el) && !motion.matches) continue;
        el.style.setProperty('--mh-tilt-x', (motion.matches ? 0 : x) + 'deg');
        el.style.setProperty('--mh-tilt-y', (motion.matches ? 0 : y) + 'deg');
      }
    };
    const queue = () => { if (!frame) frame = requestAnimationFrame(render); };
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(entries => {
        for (const e of entries) { if (e.isIntersecting) visible.add(e.target); else visible.delete(e.target); }
        queue();
      }, {rootMargin:'80px'});
      layers.forEach(el => observer.observe(el));
      const reveal = new IntersectionObserver(entries => {
        for (const e of entries) if (e.isIntersecting) {
          e.target.classList.add('mh-revealed'); reveal.unobserve(e.target);
        }
      }, {threshold:0.08});
      root.querySelectorAll('main section h2, .mh-why-photo, .mh-integration-network, .mh-analytics-stage, .mh-platform-showcase, .mh-why-reason').forEach(el => {
        if (!motion.matches && el.getBoundingClientRect().top > innerHeight) {
          el.classList.add('mh-reveal'); reveal.observe(el);
        }
      });
    } else layers.forEach(el => visible.add(el));
    const orientation = e => {
      if (!tilt || motion.matches || e.beta == null || e.gamma == null) return;
      if (!baseline) baseline = [e.beta,e.gamma];
      x = clamp((e.beta-baseline[0])*.08, 2);
      y = clamp((e.gamma-baseline[1])*.08, 2);
      queue();
    };
    const stop = () => {
      tilt = false; baseline = null; x = y = 0;
      removeEventListener('deviceorientation',orientation);
      layers.forEach(el => {el.style.setProperty('--mh-tilt-x','0deg');el.style.setProperty('--mh-tilt-y','0deg');});
    };
    // Automatic tilt only where no explicit permission gesture is required.
    const startTilt = () => {
      if (tilt || motion.matches || document.hidden || !window.isSecureContext ||
          !('DeviceOrientationEvent' in window) || !matchMedia('(pointer: coarse)').matches ||
          typeof DeviceOrientationEvent.requestPermission === 'function') return;
      tilt = true; baseline = null;
      addEventListener('deviceorientation',orientation,{passive:true});
    };
    startTilt();
    motion.addEventListener('change', () => {
      if (motion.matches) {stop();root.querySelectorAll('.mh-reveal').forEach(el=>el.classList.add('mh-revealed'));}
      else startTilt();
    });
    document.addEventListener('visibilitychange',()=>{if(document.hidden) stop();else startTilt();});
    addEventListener('orientationchange',()=>{baseline=null;x=y=0;queue();});
    root.querySelectorAll('[data-mh-swipe]').forEach(track => {
      let scheduled = false;
      const updateSwipe = () => {
        scheduled = false;
        const active = !motion.matches && track.scrollWidth > track.clientWidth;
        const rect = track.getBoundingClientRect();
        const children = Array.from(track.children);
        const offsets = children.map(child => {
          if (!active) return 0;
          const r = child.getBoundingClientRect();
          return clamp((rect.left+rect.width/2-r.left-r.width/2)*.025,8);
        });
        children.forEach((child, i) => {
          child.style.setProperty('--mh-swipe-offset', offsets[i]+'px');
        });
      };
      track.addEventListener('scroll',()=>{if(!scheduled){scheduled=true;requestAnimationFrame(updateSwipe);}},{passive:true});
      addEventListener('resize',updateSwipe,{passive:true});
      motion.addEventListener('change',updateSwipe);
      updateSwipe();
    });
  }
})();
});
</script>
