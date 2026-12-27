(() => {
  'use strict';

  // Optimizers may evaluate the same bundle twice. Keep a single runtime.
  if (window.__mhDrillNavBooted) return;
  window.__mhDrillNavBooted = true;

  const instances = new Map();
  const controls = new Map();
  const floaters = new Map();
  const customTriggerClaims = new Set();
  const stats = { fullScans: 0, rootScans: 0, mutationBatches: 0, mutationRecords: 0, scopeScans: 0, flushes: 0, panelMounts: 0, panelUpdates: 0, panelIndexes: 0 };
  const hasMobile = () => {
    for (const item of instances.values()) if (item.isMobile()) return true;
    return false;
  };
  let active = false;
  let observer = null;
  let availabilityObserver = null;
  let availabilityTargets = new Set();
  let attributeObserver = null;
  let headerTargets = new Set();
  let headerSubtrees = new Set();
  const headerSelector = 'header,[role="banner"],.elementor-location-header,[data-elementor-type="header"],.mhdn-observe-scope';
  let frame = 0;
  const cleanup = [];
  const dirty = new Set();
  const listen = (target, type, fn, options, bag = cleanup) => {
    target.addEventListener(type, fn, options);
    bag.push(() => target.removeEventListener(type, fn, options));
  };
  const attr = (el, key, value) => {
    if (value === null) { if (el.hasAttribute(key)) el.removeAttribute(key); }
    else if (el.getAttribute(key) !== String(value)) el.setAttribute(key, value);
  };

  const queryAll = (root, selector) => Array.from(root.querySelectorAll(selector));
  const labels = (() => {
    const lang = (document.documentElement.lang || 'en').toLowerCase();
    return lang.startsWith('fa') ? ['باز کردن منو', 'بستن منو'] :
      (lang.startsWith('ar') ? ['فتح القائمة', 'إغلاق القائمة'] : ['Open menu', 'Close menu']);
  })();
  const isInteractive = (el) => !!el && (
    /^(BUTTON|INPUT|SELECT|TEXTAREA)$/.test(el.tagName) ||
    (el.tagName === 'A' && el.hasAttribute('href'))
  );

  const cssEscape = (value) => {
    if (window.CSS && typeof window.CSS.escape === 'function') {
      return window.CSS.escape(value);
    }
    return String(value).replace(/([ #;?%&,.+*~\\':"!^$\[\]()=>|/@])/g, '\\$1');
  };

  class MHDrillNavInstance {
    constructor(root) {
      this.root = root;
      this.id = root.dataset.mhdnRoot || 'main-menu';
      this.state = 'closed';
      this.duration = Math.max(0, parseInt(root.dataset.duration || '220', 10));
      this.breakpoint = Math.max(320, parseInt(root.dataset.breakpoint || '1024', 10));
      this.overlayClose = root.dataset.overlayClose !== '0';
      this.escapeClose = root.dataset.escapeClose !== '0';
      this.resetOnClose = root.dataset.resetOnClose !== '0';
      this.drawer = root.querySelector('.mhdn-drawer');
      if (this.drawer && !this.drawer.hasAttribute('tabindex')) this.drawer.setAttribute('tabindex', '-1');
      this.cleanups = [];
      this.placeholder = null;
      // Escape transformed/overflow-clipped builder wrappers; preserve origin
      // for an explicit destroy(). Normal wp_body_open output is already here.
      if (root.parentElement !== document.body) {
        this.placeholder = document.createComment('MH DrillNav origin');
        root.before(this.placeholder);
        document.body.appendChild(root);
      }
      this.panels = [];
      this.panelMap = new Map();
      this.panelKeys = new Map();
      this.prepared = false;
      this.indexed = new Set();
      this.drillButtons = new Map();
      this.visited = new Set(['root']);
      this.appliedStack = [];
      this.background = new Map();
      this.stack = ['root'];
      this.returnFocus = null;
      this.timer = 0;
      this.motionCleanup = null;
      this.afterFrame = 0;
      this.sequence = 0;
      this.focusTimer = 0;
      this.focusSequence = 0;
      this.scrollY = 0;
      this.bodyStyle = null;
      this.locked = false;

      this.media = window.matchMedia('(max-width: ' + this.breakpoint + 'px)');
      this.bind();
      if (this.isMobile()) this.preparePanels();
      this.updateTriggers(false);
      this.root.dataset.mhdnReady = '1';
    }

    preparePanels() {
      if (this.prepared) return;
      this.panels = queryAll(this.root, '[data-panel-id]');
      this.panelMap = new Map(this.panels.map(panel => [panel.dataset.panelId, panel]));
      this.panelKeys = new Map(this.panels.map(panel => [panel.dataset.panelKey, panel]));
      this.prepared = true;
      this.panels.forEach(panel => this.indexPanel(panel));
      this.applyPanelState();
    }

    bind() {
      listen(this.root, 'click', (event) => {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const close = event.target.closest('[data-mhdn-close]');
        if (close) {
          event.preventDefault();
          this.close();
          return;
        }

        if (this.overlayClose && event.target.closest('[data-mhdn-overlay]')) {
          event.preventDefault();
          this.close();
          return;
        }

        const drill = event.target.closest('[data-mhdn-open-panel]');
        if (drill) {
          event.preventDefault();
          this.go(drill.dataset.mhdnOpenPanel);
          return;
        }

        const back = event.target.closest('[data-mhdn-back]');
        if (back) {
          event.preventDefault();
          this.back();
          return;
        }

        const link = event.target.closest('a[href]');
        if (link && !event.defaultPrevented && !event.ctrlKey && !event.metaKey &&
            !event.altKey && !event.shiftKey && event.button === 0 &&
            !link.hasAttribute('download') && (!link.target || link.target === '_self') &&
            this.isSamePageAnchor(link)) {
          event.preventDefault();
          this.closeForAnchor(link);
        }
      }, false, this.cleanups);
      const onBreakpoint = () => {
        if (!this.isMobile() && this.state !== 'closed') this.forceClose({ skipFocus: true });
        if (this.isMobile()) {
          this.preparePanels();
          refresh();
        } else {
          this.updateTriggers(false);
          syncFloatingFallback();
          if (!hasMobile()) {
            stopObserver();
            if (frame) { window.cancelAnimationFrame(frame); frame = 0; }
            dirty.clear();
          }
        }
      };
      if (this.media.addEventListener) listen(this.media, 'change', onBreakpoint, false, this.cleanups);
      else {
        this.media.addListener(onBreakpoint);
        this.cleanups.push(() => this.media.removeListener(onBreakpoint));
      }
    }

    isMobile() {
      return this.media.matches;
    }

    effectiveDuration() {
      if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return 1;
      }
      return this.duration;
    }

    cancelTimer() {
      if (this.afterFrame) { window.cancelAnimationFrame(this.afterFrame); this.afterFrame = 0; }
      if (this.motionCleanup) { this.motionCleanup(); this.motionCleanup = null; }
      if (this.timer) {
        window.clearTimeout(this.timer);
        this.timer = 0;
      }
      this.sequence += 1;
    }

    cancelFocusTimer() {
      if (this.focusTimer) {
        window.clearTimeout(this.focusTimer);
        this.focusTimer = 0;
      }
      this.focusSequence += 1;
    }

    schedule(callback, delay) {
      const token = ++this.sequence;
      this.timer = window.setTimeout(() => {
        this.timer = 0;
        if (token === this.sequence) {
          callback();
        }
      }, delay);
    }

    scheduleMotion(callback) {
      const duration = this.effectiveDuration();
      if (duration <= 1) { this.schedule(callback, 0); return; }
      let done = false;
      const remove = () => this.drawer.removeEventListener('transitionend', onEnd);
      const finish = () => {
        if (done) return;
        done = true;
        remove();
        this.motionCleanup = null;
        if (this.timer) { clearTimeout(this.timer); this.timer = 0; }
        callback();
      };
      const onEnd = event => {
        if (event.target === this.drawer && event.propertyName === 'transform') finish();
      };
      this.drawer.addEventListener('transitionend', onEnd);
      this.motionCleanup = () => { done = true; remove(); };
      // Hidden tabs, zero-distance reversals and overridden CSS may not emit
      // transitionend. The bound is a safety net, not the animation clock.
      this.schedule(finish, duration + 80);
    }

    open(trigger = null) {
      if (!this.isMobile()) {
        return false;
      }
      this.preparePanels();
      if (this.state === 'open' || this.state === 'opening') {
        return true;
      }

      instances.forEach(instance => {
        if (instance !== this && instance.state !== 'closed') instance.forceClose({ skipFocus: true });
      });
      this.cancelTimer();
      this.cancelFocusTimer();
      if (!this.returnFocus) {
        this.returnFocus = trigger || document.activeElement;
      } else if (trigger) {
        this.returnFocus = trigger;
      }

      this.root.removeAttribute('inert');
      this.root.setAttribute('aria-hidden', 'false');
      this.lockScroll();
      this.setState('opening');
      this.updateTriggers(true);
      // Focus first, then isolate the background; do not aria-hide the focused
      // trigger's ancestor while focus is still in that ancestor.
      this.drawer.focus({ preventScroll: true });
      this.isolateBackground();

      this.scheduleMotion(() => {
        this.setState('open');
        this.focusInitial();
      });
      return true;
    }

    close(options = {}) {
      const settings = Object.assign({
        restoreScroll: true,
        returnFocus: true,
        after: null,
      }, options);

      if (this.state === 'closed' || this.state === 'closing') {
        return false;
      }

      this.cancelTimer();
      this.cancelFocusTimer();
      this.setState('closing');
      this.updateTriggers(false);
      this.scheduleMotion(() => this.finishClose(settings));
      return true;
    }

    forceClose(options = {}) {
      const settings = Object.assign({ skipFocus: false, restoreScroll: true }, options);
      this.cancelTimer();
      this.cancelFocusTimer();
      this.finishClose({
        restoreScroll: settings.restoreScroll,
        returnFocus: !settings.skipFocus,
        after: null,
      });
      return true;
    }

    finishClose(options) {
      this.setState('closed');
      this.releaseBackground();
      this.unlockScroll(options.restoreScroll !== false);
      syncFloatingFallback();
      this.updateTriggers(false);

      // Move focus out before hiding this subtree from assistive technology.
      // The fallback is already synchronized by setState, so it can receive
      // focus again on sites that do not use an external header control.
      if (options.returnFocus !== false && this.returnFocus && typeof this.returnFocus.focus === 'function' && document.contains(this.returnFocus)) {
        try {
          this.returnFocus.focus({ preventScroll: true });
        } catch (_) {
          this.returnFocus.focus();
        }
      }
      if (this.root.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
        document.activeElement.blur();
      }
      this.root.setAttribute('inert', '');
      this.root.setAttribute('aria-hidden', 'true');
      if (this.resetOnClose) this.reset();
      this.returnFocus = null;

      if (typeof options.after === 'function') {
        this.afterFrame = window.requestAnimationFrame(() => { this.afterFrame = 0; options.after(); });
      }
    }

    toggle(trigger = null) {
      if (this.state === 'closed' || this.state === 'closing') {
        return this.open(trigger);
      }
      return this.close();
    }

    setState(state) {
      this.state = state;
      this.root.dataset.state = state;
      syncFloatingFallback();
    }

    reset() {
      this.stack = ['root'];
      this.visited.forEach(id => { const panel = this.panelMap.get(id); if (panel) panel.scrollTop = 0; });
      this.applyPanelState();
      return true;
    }

    go(target) {
      if (!this.panelMap.has(target) || this.state === 'closing' || this.state === 'closed') {
        return false;
      }

      const current = this.stack[this.stack.length - 1];
      if (target === current) {
        return true;
      }

      const panel = this.panelMap.get(target);
      const parent = panel.dataset.parentPanel || 'root';
      this.stack = parent === current ? this.stack.concat(target) : this.buildStack(target);
      this.applyPanelState();
      this.focusActivePanelAfterTransition(target, '[data-mhdn-back]');
      return true;
    }

    openPanel(key) {
      if (!this.isMobile()) {
        return false;
      }

      this.preparePanels();
      let panel = this.panelMap.get(key);
      if (!panel) {
        panel = this.panelKeys.get(key);
      }
      if (!panel) {
        return false;
      }

      if (this.state === 'closed' || this.state === 'closing') {
        if (!this.open()) {
          return false;
        }
      }

      const panelId = panel.dataset.panelId;
      this.stack = this.buildStack(panelId);
      this.applyPanelState();
      this.focusActivePanelAfterTransition(panelId, '[data-mhdn-back]');
      return true;
    }

    buildStack(target) {
      const out = [];
      let cursor = target;
      const seen = new Set();

      while (cursor && !seen.has(cursor) && this.panelMap.has(cursor)) {
        seen.add(cursor);
        out.unshift(cursor);
        if (cursor === 'root') {
          break;
        }
        const panel = this.panelMap.get(cursor);
        cursor = panel ? (panel.dataset.parentPanel || 'root') : 'root';

      }

      if (out[0] !== 'root') {
        out.unshift('root');
      }
      return out;
    }

    back() {
      if (this.stack.length <= 1 || this.state === 'closing' || this.state === 'closed') {
        return false;
      }

      const leaving = this.stack.pop();
      const activeId = this.stack[this.stack.length - 1];
      this.applyPanelState();
      this.focusActivePanelAfterTransition(activeId, '[data-mhdn-open-panel="' + cssEscape(leaving) + '"]');
      return true;
    }

    focusActivePanelAfterTransition(expectedPanelId, selector) {
      const delay = this.effectiveDuration();
      this.cancelFocusTimer();
      const token = ++this.focusSequence;
      this.focusTimer = window.setTimeout(() => {
        this.focusTimer = 0;
        if (token !== this.focusSequence || (this.state !== 'open' && this.state !== 'opening')) {
          return;
        }
        const active = this.activePanel();
        if (!active || active.dataset.panelId !== expectedPanelId) {
          return;
        }
        const target = active.querySelector(selector);
        if (target && typeof target.focus === 'function') {
          target.focus({ preventScroll: true });
        }
      }, delay);
    }

    applyPanelState() {
      const current = this.stack[this.stack.length - 1];
      const oldCurrent = this.appliedStack[this.appliedStack.length - 1];
      const panel = this.panelMap.get(current);
      this.mountPanel(panel);
      this.visited.add(current);
      if (oldCurrent && oldCurrent !== current) {
        const leaving = this.panelMap.get(oldCurrent);
        if (leaving && leaving.contains(document.activeElement)) this.drawer.focus({ preventScroll: true });
      }
      const changed = new Set([...this.appliedStack, ...this.stack]);
      changed.forEach(id => {
        const node = this.panelMap.get(id);
        if (!node) return;
        const isActive = id === current;
        const previous = this.stack.includes(id) && !isActive;
        const signature = isActive ? 'active' : (previous ? 'previous' : 'idle');
        if (node.dataset.mhdnPanelState !== signature) {
          node.classList.toggle('is-active', isActive);
          node.classList.toggle('is-previous', previous);
          attr(node, 'aria-hidden', isActive ? 'false' : 'true');
          attr(node, 'inert', isActive ? null : '');
          node.dataset.mhdnPanelState = signature;
          stats.panelUpdates++;
        }
        const buttons = this.drillButtons.get(id);
        if (buttons) buttons.forEach(button => attr(button, 'aria-expanded', this.stack.includes(id) ? 'true' : 'false'));
      });
      this.appliedStack = this.stack.slice();
    }

    indexPanel(panel) {
      if (!panel || this.indexed.has(panel) || panel.querySelector('template[data-mhdn-panel-content]')) return;
      this.indexed.add(panel);
      stats.panelIndexes++;
      queryAll(panel, '[data-mhdn-open-panel]').forEach(button => {
        const target = button.dataset.mhdnOpenPanel;
        if (!this.drillButtons.has(target)) this.drillButtons.set(target, new Set());
        this.drillButtons.get(target).add(button);
        attr(button, 'aria-expanded', this.stack.includes(target) ? 'true' : 'false');
      });
    }

    mountPanel(panel) {
      if (!panel) return;
      const template = panel.querySelector('template[data-mhdn-panel-content]');
      if (template && template.content) {
        // Move, not clone: a submenu can never gain duplicate IDs or links.
        panel.appendChild(template.content);
        template.remove();
        panel.dataset.mhdnMounted = '1';
        stats.panelMounts++;
      }
      this.indexPanel(panel);
    }

    activePanel() {
      return this.panelMap.get(this.stack[this.stack.length - 1]) || null;
    }

    focusInitial() {
      if (this.state !== 'open') {
        return;
      }
      const panel = this.activePanel();
      const target = (panel && panel.querySelector('[data-mhdn-back],a[href],button:not([disabled])')) || this.root.querySelector('[data-mhdn-close]') || this.drawer;
      if (target && typeof target.focus === 'function') {
        target.focus({ preventScroll: true });
      }
    }

    onKeydown(event) {
      if (this.state === 'closed') {
        return;
      }

      if (event.key === 'Escape' && this.escapeClose) {
        event.preventDefault();
        this.close();
        return;
      }

      if (event.key !== 'Tab') {
        return;
      }

      const focusable = this.focusables();
      if (!focusable.length) {
        event.preventDefault();
        return;
      }

      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      } else if (!this.drawer.contains(document.activeElement)) {
        event.preventDefault();
        first.focus();
      }
    }

    focusables() {
      const selector = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
      const areas = [this.root.querySelector('.mhdn-drawer__topbar'), this.activePanel(), this.root.querySelector('.mhdn-utilities')];
      return areas.filter(Boolean).flatMap(area => queryAll(area, selector)).filter(el =>
        !el.closest('[inert]') && el.getAttribute('aria-hidden') !== 'true' &&
        el.getAttribute('aria-disabled') !== 'true' && el.getClientRects().length > 0 &&
        getComputedStyle(el).visibility !== 'hidden');
    }

    updateTriggers(expanded) {
      controls.forEach(record => {
        if (record.id === this.id) applyControl(record, this, expanded);
      });
    }

    lockScroll() {
      if (this.locked) return;
      this.locked = true;
      this.scrollY = window.scrollY || 0;
      this.scrollX = window.scrollX || 0;
      const body = document.body;
      const html = document.documentElement;
      const properties = ['position','top','left','right','width','padding-right','padding-left'];
      this.bodyStyle = new Map(properties.map(key => [key, [body.style.getPropertyValue(key), body.style.getPropertyPriority(key)]]));
      this.htmlOverflow = [html.style.getPropertyValue('overflow'), html.style.getPropertyPriority('overflow')];
      this.hadLockClass = html.classList.contains('mhdn-scroll-locked');
      const scrollbar = Math.max(0, window.innerWidth - html.clientWidth);
      const computed = getComputedStyle(body);
      if (scrollbar) {
        const side = computed.direction === 'rtl' ? 'padding-left' : 'padding-right';
        body.style.setProperty(side, (parseFloat(computed.getPropertyValue(side)) || 0) + scrollbar + 'px', 'important');
      }
      body.style.setProperty('position', 'fixed', 'important');
      body.style.setProperty('top', -this.scrollY + 'px', 'important');
      body.style.setProperty('left', '0', 'important');
      body.style.setProperty('right', '0', 'important');
      body.style.setProperty('width', '100%', 'important');
      html.style.setProperty('overflow', 'hidden', 'important');
      html.classList.add('mhdn-scroll-locked');
    }

    unlockScroll(restore = true) {
      if (!this.locked) return;
      this.locked = false;
      const body = document.body;
      const html = document.documentElement;
      (this.bodyStyle || new Map()).forEach(([value, priority], key) => {
        if (value) body.style.setProperty(key, value, priority);
        else body.style.removeProperty(key);
      });
      if (this.htmlOverflow && this.htmlOverflow[0]) html.style.setProperty('overflow', ...this.htmlOverflow);
      else html.style.removeProperty('overflow');
      if (!this.hadLockClass) html.classList.remove('mhdn-scroll-locked');
      if (restore) {
        const behavior = html.style.getPropertyValue('scroll-behavior');
        const priority = html.style.getPropertyPriority('scroll-behavior');
        html.style.setProperty('scroll-behavior', 'auto', 'important');
        window.scrollTo(this.scrollX, this.scrollY);
        if (behavior) html.style.setProperty('scroll-behavior', behavior, priority);
        else html.style.removeProperty('scroll-behavior');
      }
      this.bodyStyle = null;
    }

    isolateBackground() {
      Array.from(document.body.children).forEach(element => {
        if (element === this.root || /^(SCRIPT|STYLE|LINK|TEMPLATE)$/.test(element.tagName) || this.background.has(element)) return;
        this.background.set(element, element.getAttribute('inert'));
        attr(element, 'inert', '');
      });
    }

    releaseBackground() {
      this.background.forEach((value, element) => attr(element, 'inert', value));
      this.background.clear();
    }

    destroy() {
      this.forceClose({ skipFocus: true });
      this.reset();
      this.cleanups.splice(0).forEach(off => off());
      this.indexed.clear();
      this.drillButtons.clear();
      this.root.removeAttribute('data-mhdn-ready');
      if (this.placeholder && this.placeholder.parentNode && this.root.isConnected) this.placeholder.replaceWith(this.root);
      else if (this.placeholder) this.placeholder.remove();
      this.placeholder = null;
    }

    isSamePageAnchor(link) {
      try {
        const url = new URL(link.href, window.location.href);
        if (!url.hash || url.origin !== window.location.origin || url.pathname !== window.location.pathname || url.search !== window.location.search) return false;
        let id = '';
        try { id = decodeURIComponent(url.hash.slice(1)); } catch (_) { return false; }
        return !!id && !!document.getElementById(id);
      } catch (_) {
        return false;
      }
    }

    closeForAnchor(link) {
      let url;
      try {
        url = new URL(link.href, window.location.href);
      } catch (_) {
        this.close();
        return;
      }

      let id = '';
      try {
        id = decodeURIComponent(url.hash.slice(1));
      } catch (_) {
        this.close();
        return;
      }
      const target = id ? document.getElementById(id) : null;
      if (!target) {
        this.close();
        return;
      }

      this.close({
        restoreScroll: false,
        returnFocus: false,
        after: () => {
          if (!target.isConnected) return;
          if (window.location.hash !== url.hash && window.history && typeof window.history.pushState === 'function') {
            window.history.pushState(null, '', url.hash);
          }
          // Do not let a theme's global smooth-scroll restart from the top
          // after unlocking a fixed body. Move and focus the destination once.
          const html = document.documentElement;
          const behavior = html.style.getPropertyValue('scroll-behavior');
          const priority = html.style.getPropertyPriority('scroll-behavior');
          html.style.setProperty('scroll-behavior', 'auto', 'important');
          target.scrollIntoView({ block: 'start', behavior: 'auto' });
          if (behavior) html.style.setProperty('scroll-behavior', behavior, priority);
          else html.style.removeProperty('scroll-behavior');
          const temporaryTabindex = !target.hasAttribute('tabindex') && target.tabIndex < 0;
          if (temporaryTabindex) target.setAttribute('tabindex', '-1');
          try { target.focus({ preventScroll: true }); } finally {
            if (temporaryTabindex) target.removeAttribute('tabindex');
          }
        },
      });
    }
  }

  const trackedAttributes = ['data-mhdn-trigger','data-mhdn-label-open','data-mhdn-label-close',
    'aria-label','aria-controls','aria-expanded','aria-haspopup','tabindex','role','data-mhdn-auto-trigger'];
  const triggerSelector = '.mhdn-open,[data-mhdn-trigger]';
  const discoverSelector = triggerSelector + ',[data-mhdn-root],.mhdn-floating[data-mhdn-floating]';

  function restoreControl(record) {
    record.original.forEach((value, key) => {
      // Explicit data bindings and label metadata belong to the integrator;
      // restoring them would undo a deliberate removeAttribute()/AJAX update.
      if ((!record.widget && key === 'data-mhdn-trigger') || key === 'data-mhdn-label-open' || key === 'data-mhdn-label-close') return;
      attr(record.element, key, value);
    });
  }

  function applyControl(record, instance, expanded) {
    const el = record.element;
    if (!el.isConnected) return;
    // On desktop restore semantics owned by the original header. A generated
    // data attribute can stay: the click delegate checks the media query first.
    if (!instance || !instance.isMobile() || (el.tagName === 'A' && (el.hasAttribute('download') || (el.target && el.target.toLowerCase() !== '_self')))) {
      ['aria-label','aria-controls','aria-expanded','aria-haspopup','tabindex','role'].forEach(key => attr(el, key, record.original.get(key)));
      return;
    }
    if (!isInteractive(el)) {
      if (!el.hasAttribute('tabindex')) attr(el, 'tabindex', '0');
      if (!el.hasAttribute('role')) attr(el, 'role', 'button');
    }
    // An anchor opens a dialog on mobile, but remains a native link on desktop.
    if (el.tagName === 'A' && !blockedControl(el)) attr(el, 'role', 'button');
    attr(el, 'aria-haspopup', 'dialog');
    attr(el, 'aria-expanded', expanded ? 'true' : 'false');
    attr(el, 'aria-controls', instance.root.id);
    attr(el, 'aria-label', expanded ? record.closeLabel : record.openLabel);
  }

  function registerControl(element, widget = null) {
    if (!element || !element.isConnected || element.closest('.mhdn-root')) return;
    let record = controls.get(element);
    if (!record) {
      record = {
        element, widget,
        original: new Map(trackedAttributes.map(key => [key, element.getAttribute(key)])),
        id: element.getAttribute('data-mhdn-trigger') || 'main-menu',
        openLabel: element.getAttribute('data-mhdn-label-open') || element.getAttribute('aria-label') || labels[0],
        closeLabel: element.getAttribute('data-mhdn-label-close') || labels[1],
      };
      controls.set(element, record);
    } else {
      if (widget) record.widget = widget;
      record.id = element.getAttribute('data-mhdn-trigger') || 'main-menu';
    }
    if (record.widget) {
      attr(element, 'data-mhdn-trigger', record.id);
      attr(element, 'data-mhdn-auto-trigger', '1');
    }
    const instance = instances.get(record.id);
    applyControl(record, instance, !!instance && (instance.state === 'open' || instance.state === 'opening'));
  }

  function controlIn(widget) {
    return isInteractive(widget) ? widget : (widget.querySelector('button,a,[role="button"]') || widget);
  }

  function reconcileControls() {
    controls.forEach((record, element) => {
      const valid = element.isConnected && (record.widget
        ? record.widget.isConnected && record.widget.classList.contains('mhdn-open') && controlIn(record.widget) === element
        : element.hasAttribute('data-mhdn-trigger'));
      if (!valid) {
        restoreControl(record);
        controls.delete(element);
      }
    });
    floaters.forEach((id, element) => { if (!element.isConnected) floaters.delete(element); });
    instances.forEach((instance, id) => {
      if (!instance.root.isConnected) { instance.destroy(); instances.delete(id); }
    });
  }

  function discover(scope = document) {
    if (!scope || (scope !== document && !scope.isConnected)) return;
    // Discover root shells first. Desktop never enumerates header controls or
    // indexes menu panels; the breakpoint listener wakes the full runtime.
    let nodes = null;
    const collect = selector => {
      const matches = [];
      if (scope.nodeType === 1 && scope.matches(selector)) matches.push(scope);
      if (scope.querySelectorAll) matches.push(...scope.querySelectorAll(selector));
      return matches;
    };
    if (hasMobile()) nodes = collect(discoverSelector);
    const roots = nodes ? nodes.filter(node => node.hasAttribute('data-mhdn-root')) : collect('[data-mhdn-root]');
    if (scope === document) stats.rootScans++;
    roots.forEach(root => {
      const id = root.dataset.mhdnRoot || 'main-menu';
      if (instances.has(id) || !root.querySelector('.mhdn-drawer') || !root.querySelector('[data-panel-id="root"]')) return;
      const instance = new MHDrillNavInstance(root);
      instances.set(id, instance);
    });
    if (!hasMobile()) return;
    if (scope === document) stats.fullScans++;
    else stats.scopeScans++;
    if (!nodes) nodes = collect(discoverSelector);
    nodes.forEach(node => {
      if (node.matches('.mhdn-floating[data-mhdn-floating]')) floaters.set(node, node.dataset.mhdnFloating || 'main-menu');
      if (node.closest('.mhdn-root')) return;
      if (node.classList.contains('mhdn-open') && !node.closest('.mhdn-floating')) registerControl(controlIn(node), node);
      else if (node.hasAttribute('data-mhdn-trigger')) registerControl(node);
    });
  }

  function blockedControl(el) {
    return el.matches(':disabled') || !!el.closest('[aria-disabled="true"]') ||
      (el.tagName === 'A' && (el.hasAttribute('download') || (el.target && el.target.toLowerCase() !== '_self')));
  }

  function usableControl(el) {
    if (!el.isConnected || blockedControl(el) || el.closest('[hidden],[inert],[aria-hidden="true"]')) return false;
    const style = getComputedStyle(el);
    if (style.visibility !== 'visible' || style.pointerEvents === 'none') return false;
    // Only test layout presence before a page claim, never viewport position.
    // Off-screen controls still own the page; scroll is not a visibility signal.
    if (!Array.from(el.getClientRects()).some(rect => rect.width > 0 && rect.height > 0)) return false;
    for (let node = el; node; node = node.parentElement) {
      if (getComputedStyle(node).opacity === '0') return false;
    }
    return true;
  }

  function watchAvailability(targets) {
    if (availabilityTargets.size === targets.size && Array.from(targets).every(el => availabilityTargets.has(el))) return;
    if (availabilityObserver) availabilityObserver.disconnect();
    availabilityTargets = targets;
    availabilityObserver = null;
    if (!targets.size || typeof MutationObserver !== 'function') return;
    // Only watch ancestors of initially unavailable controls, not every style
    // mutation on a busy Elementor page. Stop watching once a claim is made.
    availabilityObserver = new MutationObserver(() => queueScope(null));
    targets.forEach(el => availabilityObserver.observe(el, {
      attributes: true, attributeFilter: ['class','style','hidden','inert','aria-hidden','open'],
    }));
  }

  function syncFloatingFallback() {
    if (!active) return;
    const external = new Map();
    controls.forEach(record => {
      if (!record.element.isConnected || record.element.closest('.mhdn-floating')) return;
      if (!external.has(record.id)) external.set(record.id, []);
      external.get(record.id).push(record.element);
    });
    const pending = new Set();
    instances.forEach(instance => {
      if (!instance.isMobile() || instance.state !== 'closed' || customTriggerClaims.has(instance.id)) return;
      const candidates = external.get(instance.id) || [];
      if (candidates.some(usableControl)) {
        customTriggerClaims.add(instance.id);
      } else if (instance.root.dataset.observeTriggers !== '0') {
        candidates.forEach(el => {
          for (let node = el; node; node = node.parentElement) pending.add(node);
        });
      }
    });
    watchAvailability(pending);
    floaters.forEach((id, floating) => {
      const instance = instances.get(id);
      const candidates = external.get(id) || [];
      // A valid claim survives scrolling, hidden sticky clones, temporary DOM
      // removal and re-init. Explicitly disabling all present custom controls
      // is different: allow fallback until one is enabled again.
      const allBlocked = candidates.length > 0 && candidates.every(blockedControl);
      const claimed = customTriggerClaims.has(id) && !allBlocked;
      const reason = !instance ? 'no-instance' : (!instance.isMobile() ? 'desktop' :
        (instance.state !== 'closed' ? 'menu-open' : (claimed ? 'custom-trigger' : '')));
      if (floating.hidden !== !!reason) floating.hidden = !!reason;
      attr(floating, 'data-mhdn-suppressed', reason || null);
    });
  }

  function flushDirty() {
    frame = 0;
    if (!active || (instances.size > 0 && !hasMobile())) { dirty.clear(); return; }
    stats.flushes++;
    reconcileControls();
    const scopes = Array.from(dirty).filter(scope => scope.isConnected);
    dirty.clear();
    // Skip nested scopes when the same batch already scans their ancestor.
    const scopeSet = new Set(scopes);
    scopes.filter(scope => {
      for (let parent = scope.parentElement; parent; parent = parent.parentElement) {
        if (scopeSet.has(parent)) return false;
      }
      return true;
    }).forEach(discover);
    syncFloatingFallback();
    instances.forEach(instance => {
      if (instance.state !== 'closed') instance.isolateBackground();
    });
    startObserver();
    syncHeaderTargets();
  }

  function queueScope(scope) {
    if (scope && scope.nodeType === 1) dirty.add(scope);
    if (!frame) frame = window.requestAnimationFrame(flushDirty);
  }

  function stopObserver() {
    if (observer) { observer.disconnect(); observer = null; }
    if (attributeObserver) { attributeObserver.disconnect(); attributeObserver = null; }
    headerTargets = new Set();
    headerSubtrees = new Set();
    if (availabilityObserver) availabilityObserver.disconnect();
    availabilityObserver = null;
    availabilityTargets = new Set();
  }

  const attributeOptions = { attributes: true, attributeOldValue: true,
    attributeFilter: ['class','data-mhdn-trigger','href','role','disabled','aria-disabled','target','download'] };

  function syncHeaderTargets() {
    if (!attributeObserver) return;
    const candidates = new Set(document.querySelectorAll(headerSelector));
    const subtreeTargets = new Set(candidates);
    controls.forEach(record => {
      if (!record.element.closest('.mhdn-floating')) {
        candidates.add(record.widget || record.element);
        subtreeTargets.add(record.widget || record.element);
        // Preserve disabled-ancestor behavior without observing unrelated descendants.
        for (let el = record.element.parentElement; el; el = el.parentElement) candidates.add(el);
      }
    });
    if (candidates.size === headerTargets.size && Array.from(candidates).every(el => headerTargets.has(el)) &&
        subtreeTargets.size === headerSubtrees.size && Array.from(subtreeTargets).every(el => headerSubtrees.has(el))) return;
    attributeObserver.disconnect();
    headerTargets = candidates;
    headerSubtrees = subtreeTargets;
    candidates.forEach(el => attributeObserver.observe(el, { ...attributeOptions, subtree: subtreeTargets.has(el) }));
  }

  function startObserver() {
    if (!active || !hasMobile() || observer || typeof MutationObserver !== 'function' ||
        !Array.from(instances.values()).some(instance => instance.root.dataset.observeTriggers !== '0')) return;
    const relevant = node => node.nodeType === 1 && (node.matches(discoverSelector) || !!node.querySelector(discoverSelector));
    const onChanges = changes => {
      stats.mutationBatches++;
      stats.mutationRecords += changes.length;
      for (const change of changes) {
        const target = change.target;
        if (target.nodeType !== 1 || target.closest('.mhdn-root,.mhdn-floating')) continue;
        if (change.type === 'attributes') {
          if (change.oldValue === target.getAttribute(change.attributeName)) continue;
          // Fast path for unrelated class changes (e.g. animations/sliders).
          if (change.attributeName === 'class' && !controls.has(target) && !target.matches(triggerSelector) && !/(?:^|\s)mhdn-open(?:\s|$)/.test(change.oldValue || '')) continue;
          const record = controls.get(target);
          // Do not schedule a second sweep for our own enhancement writes.
          if (change.attributeName === 'data-mhdn-trigger' && record && target.dataset.mhdnTrigger === record.id) continue;
          if (target.matches(triggerSelector) || record ||
              (change.attributeName === 'class' && /(?:^|\s)mhdn-open(?:\s|$)/.test(change.oldValue || ''))) {
            queueScope(target.closest('.mhdn-open') || target);
          } else if (['disabled','aria-disabled'].includes(change.attributeName) &&
              Array.from(controls.keys()).some(el => target.contains(el))) {
            queueScope(null);
          }
        } else {
          const wrapper = target.closest('.mhdn-open');
          if (wrapper) queueScope(wrapper);
          for (const node of change.addedNodes) {
            if (relevant(node)) queueScope(node);
            else if (attributeObserver && node.nodeType === 1 && (node.matches(headerSelector) || node.querySelector(headerSelector))) queueScope(null);
          }
          for (const node of change.removedNodes) {
            if (relevant(node) || (attributeObserver && node.nodeType === 1 && (node.matches(headerSelector) || node.querySelector(headerSelector)))) queueScope(null);
          }
          // New top-level siblings must not become focusable behind a modal.
          if (target === document.body && change.addedNodes.length) {
            instances.forEach(instance => { if (instance.state !== 'closed') instance.isolateBackground(); });
          }
        }
      }
    };
    observer = new MutationObserver(onChanges);
    const scoped = Array.from(instances.values()).every(instance => instance.root.dataset.observerScope === 'header');
    observer.observe(document.body, { childList: true, subtree: true, ...(scoped ? {} : attributeOptions) });
    if (scoped) {
      attributeObserver = new MutationObserver(onChanges);
      syncHeaderTargets();
    }
  }

  function refresh() {
    if (!active) return init();
    reconcileControls();
    discover(document);
    instances.forEach(instance => instance.updateTriggers(instance.state === 'open' || instance.state === 'opening'));
    syncFloatingFallback();
    startObserver();
    syncHeaderTargets();
    return true;
  }

  function eventTrigger(event) {
    if (!hasMobile()) return null;
    const target = event.target;
    if (!target || typeof target.closest !== 'function') return null;
    let element = target.closest('[data-mhdn-trigger]');
    if (!element) {
      const widget = target.closest('.mhdn-open');
      if (widget && !widget.closest('.mhdn-root,.mhdn-floating')) {
        const candidate = controlIn(widget);
        if (candidate === target || candidate.contains(target)) {
          registerControl(candidate, widget);
          syncHeaderTargets();
          element = candidate;
          syncFloatingFallback();
        }
      }
    }
    if (element && !controls.has(element)) {
      registerControl(element);
      syncHeaderTargets();
      syncFloatingFallback();
    }
    return element && controls.has(element) ? element : null;
  }

  function init() {
    if (active) return refresh();
    if (!document.body) return false;
    active = true;
    discover(document);
    instances.forEach(instance => instance.updateTriggers(false));
    syncFloatingFallback();
    startObserver();

    listen(document, 'click', event => {
      if (!hasMobile()) return;
      // A theme may already cancel '#' header links for smooth scrolling.
      // An explicit DrillNav trigger still owns the mobile action.
      if (event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
      const trigger = eventTrigger(event);
      if (!trigger || blockedControl(trigger)) return;
      const instance = instances.get(trigger.dataset.mhdnTrigger || 'main-menu');
      if (!instance || !instance.isMobile()) return;
      event.preventDefault();
      instance.toggle(trigger);
    });
    listen(document, 'keydown', event => {
      if (!hasMobile()) return;
      const current = Array.from(instances.values()).find(instance => instance.state !== 'closed');
      if (current) { current.onKeydown(event); if (event.defaultPrevented) return; }
      if (event.defaultPrevented || event.repeat || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey ||
          (event.key !== 'Enter' && event.key !== ' ')) return;
      const trigger = eventTrigger(event);
      if (!trigger || blockedControl(trigger)) return;
      const anchorSpace = trigger.tagName === 'A' && trigger.hasAttribute('href') && event.key === ' ';
      // Let native buttons and anchor Enter synthesize a single click. Only
      // synthesize Space for dialog anchors and Enter/Space for generic widgets.
      if (!anchorSpace && (isInteractive(trigger) || isInteractive(event.target))) return;
      const instance = instances.get(trigger.dataset.mhdnTrigger || 'main-menu');
      if (!instance || !instance.isMobile()) return;
      event.preventDefault();
      instance.toggle(trigger);
    });
    listen(document, 'focusin', event => {
      if (!hasMobile()) return;
      const current = Array.from(instances.values()).find(instance => instance.state !== 'closed');
      if (current && !current.drawer.contains(event.target)) current.drawer.focus({ preventScroll: true });
    });
    listen(window, 'pagehide', () => {
      instances.forEach(instance => { if (instance.state !== 'closed') instance.forceClose({ skipFocus: true }); });
      stopObserver();
      if (frame) { window.cancelAnimationFrame(frame); frame = 0; }
      dirty.clear();
    });
    listen(window, 'pageshow', event => { if (event.persisted) refresh(); else { syncFloatingFallback(); startObserver(); } });
    // CSS-only header changes within the mobile breakpoint may not mutate
    // classes (e.g. a narrower media query or an entrance animation).
    // Queue a check only while a known external control is pending a claim.
    listen(window, 'resize', () => { if (availabilityObserver) queueScope(null); }, { passive: true });
    const availabilityMotion = event => { if (availabilityTargets.has(event.target)) queueScope(null); };
    listen(document, 'transitionend', availabilityMotion, true);
    listen(document, 'animationend', availabilityMotion, true);
    listen(document, 'visibilitychange', () => { if (!document.hidden && hasMobile()) refresh(); });
    return true;
  }

  function destroy() {
    if (!active) return true;
    active = false;
    stopObserver();
    if (frame) { window.cancelAnimationFrame(frame); frame = 0; }
    dirty.clear();
    cleanup.splice(0).forEach(off => off());
    instances.forEach(instance => instance.destroy());
    instances.clear();
    controls.forEach(restoreControl);
    controls.clear();
    floaters.forEach((id, el) => { el.hidden = true; attr(el, 'data-mhdn-suppressed', 'destroyed'); });
    floaters.clear();
    // Deliberately preserve page-level ownership across destroy/init. This is
    // not stored in cookies/localStorage; a fresh document has fresh claims.
    return true;
  }

  window.MHDrillNav = {
    version: '1.4.1', init, refresh, destroy,
    open(id = 'main-menu') { const item = instances.get(id); return item ? item.open() : false; },
    close(id = 'main-menu') { const item = instances.get(id); return item ? item.close() : false; },
    toggle(id = 'main-menu') { const item = instances.get(id); return item ? item.toggle() : false; },
    reset(id = 'main-menu') { const item = instances.get(id); return item ? item.reset() : false; },
    openPanel(id = 'main-menu', panel = 'root') { const item = instances.get(id); return item ? item.openPanel(panel) : false; },
    inspect() {
      return {
        version: '1.4.1', active, runtime: !active ? 'stopped' : (hasMobile() ? 'mobile' : 'dormant'), observer: !!observer, observerMode: !observer ? 'off' : (attributeObserver ? 'header' : 'document'), attributeScopes: headerTargets.size, availabilityObserver: !!availabilityObserver, triggers: controls.size,
        globalListeners: cleanup.length, stats: { ...stats },
        instances: Array.from(instances.values()).map(item => ({
          id: item.id, state: item.state, mobile: item.isMobile(), mode: item.root.dataset.renderMode || 'eager',
          prepared: item.prepared, items: Number(item.root.dataset.itemCount || 0), panels: item.panels.length, mountedPanels: item.indexed.size, stack: item.stack.slice(),
          customTrigger: customTriggerClaims.has(item.id), listeners: item.cleanups.length,
        })),
      };
    },
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
