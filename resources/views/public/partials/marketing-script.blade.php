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
    const toggle = root.querySelector('[data-mh-tilt]');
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
      x = clamp((e.beta-baseline[0])*.12, 3);
      y = clamp((e.gamma-baseline[1])*.12, 3);
      queue();
    };
    const stop = () => {
      tilt = false; baseline = null; x = y = 0;
      removeEventListener('deviceorientation',orientation);
      if (toggle) {toggle.setAttribute('aria-pressed','false');toggle.textContent='Enable motion effects';}
      layers.forEach(el => {el.style.setProperty('--mh-tilt-x','0deg');el.style.setProperty('--mh-tilt-y','0deg');});
    };
    if (toggle && window.isSecureContext && 'DeviceOrientationEvent' in window && matchMedia('(pointer: coarse)').matches) {
      toggle.hidden = motion.matches;
      toggle.addEventListener('click', async () => {
        if (tilt) {stop();return;}
        try {
          if (typeof DeviceOrientationEvent.requestPermission === 'function' && await DeviceOrientationEvent.requestPermission() !== 'granted') {toggle.textContent='Motion permission denied';return;}
          if (motion.matches) return;
          tilt = true; baseline = null;
          addEventListener('deviceorientation',orientation,{passive:true});
          toggle.setAttribute('aria-pressed','true');toggle.textContent='Disable motion effects';
        } catch {toggle.textContent='Motion unavailable';}
      });
    }
    motion.addEventListener('change', () => {
      if (motion.matches) {stop();root.querySelectorAll('.mh-reveal').forEach(el=>el.classList.add('mh-revealed'));}
      if (toggle && window.isSecureContext && 'DeviceOrientationEvent' in window && matchMedia('(pointer: coarse)').matches) toggle.hidden=motion.matches;
    });
    document.addEventListener('visibilitychange',()=>{if(document.hidden) stop();});
    addEventListener('orientationchange',()=>{baseline=null;x=y=0;queue();});
    root.querySelectorAll('[data-mh-swipe]').forEach(track => {
      let scheduled = false;
      const updateSwipe = () => {
        scheduled = false;
        const rect = track.getBoundingClientRect();
        for (const child of track.children) {
          const r = child.getBoundingClientRect();
          const offset = motion.matches || track.scrollWidth <= track.clientWidth ? 0 : clamp((rect.left+rect.width/2-r.left-r.width/2)*.025,8);
          child.style.setProperty('--mh-swipe-offset',offset+'px');
        }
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
