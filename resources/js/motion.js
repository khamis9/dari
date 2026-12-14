/*
 * Motion that needs JavaScript (the rest is CSS in resources/css/app.css): the phone tab bar's sliding
 * circle and the loading bar at the top. Both do nothing with prefers-reduced-motion.
 */

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

/* ---------- Tab bar (components/admin-nav): kept across wire:navigate with @persist ---------- */

// A Web Animation, not a CSS transition: the page loads while the circle slides, and wire:navigate takes
// the persisted bar out of the page to swap it, which cancels a transition but not an animation.
const SLIDE = { duration: 200, easing: 'ease-out' };

const tabBar = () => document.querySelector('[data-test="tab-bar"]');

const tabLinks = (bar) => [...bar.querySelectorAll('a')];

const setCurrent = (bar, current) => {
    tabLinks(bar).forEach((link) => {
        if (link === current) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
};

// Column widths follow the labels, whose font can arrive late (Arabic is not preloaded): measure again then.
const tabSizes = new ResizeObserver(() => placeIndicator());

// Puts the gold circle behind the current tab's icon. Physical coordinates: measured, so RTL needs no case.
const placeIndicator = () => {
    const bar = tabBar();
    const indicator = bar?.querySelector('[data-tab-indicator]');

    if (!indicator) return;

    tabLinks(bar).forEach((link) => tabSizes.observe(link));

    // Hidden (desktop): back to the server-drawn pill until it shows again.
    if (!bar.offsetWidth) {
        bar.classList.remove('tabs-ready');

        return;
    }

    const pill = bar.querySelector('[aria-current="page"] [data-tab-pill]');

    if (!pill) {
        bar.classList.add('tabs-ready');
        delete indicator.dataset.placed;

        return;
    }

    const width = `${pill.offsetWidth}px`;
    const transform = `translate(${pill.offsetLeft}px, ${pill.offsetTop}px)`;
    const target = `${width} ${transform}`;

    // Appearing (first load, or from a page with no tab current): it is simply there, no slide.
    const jump = !bar.classList.contains('tabs-ready') || !indicator.dataset.placed;

    bar.classList.add('tabs-ready');

    // Already there, or on its way: the new page asks again, and the slide carries on.
    if (!jump && indicator.dataset.placed === target) return;

    // Read before cancelling: a slide under way continues from where the circle is.
    const { width: fromWidth, transform: fromTransform } = getComputedStyle(indicator);

    indicator.getAnimations().forEach((animation) => animation.cancel());
    Object.assign(indicator.style, { width, transform });
    indicator.dataset.placed = target;

    if (!jump && !reducedMotion.matches) {
        indicator.animate([{ width: fromWidth, transform: fromTransform }, { width, transform }], SLIDE);
    }
};

// The persisted bar keeps its old markup: take the current tab and the unread counts from the new page.
const syncTabBar = () => {
    const bar = tabBar();
    const state = document.querySelector('[data-tab-state]');

    if (!bar || !state) return;

    const items = JSON.parse(state.dataset.tabState);

    tabLinks(bar).forEach((link, i) => {
        const item = items[i];

        if (!item) return;

        if (item.active) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }

        if (item.aria) {
            link.setAttribute('aria-label', item.aria);
        } else {
            link.removeAttribute('aria-label');
        }

        const badge = link.querySelector('[data-tab-badge]');

        if (badge) {
            badge.textContent = item.badge > 9 ? '9+' : item.badge;
            badge.hidden = item.badge === 0;
            if (item.badge > 0) {
                badge.setAttribute('data-test', 'unread-count');
            } else {
                badge.removeAttribute('data-test');
            }
        }
    });
};

// A tap on a tab: the circle sets off and the page starts loading, both at once.
document.addEventListener('alpine:navigate', (event) => {
    const bar = tabBar();
    const { url, history } = event.detail;

    if (history || reducedMotion.matches || !bar?.classList.contains('tabs-ready') || !bar.offsetWidth) return;

    const link = tabLinks(bar).find((a) => a.href === url.href);

    if (!link) return;

    setCurrent(bar, link);
    placeIndicator();
});

document.addEventListener('alpine:navigating', (event) => {
    event.detail.onSwap(() => {
        syncTabBar();
        placeIndicator();
    });
});

document.addEventListener('livewire:navigated', placeIndicator);
window.addEventListener('resize', placeIndicator);

/* ---------- Loading bar: page changes and Livewire requests that take over 150ms ---------- */

const DELAY_MS = 150;

const bar = document.createElement('div');
bar.className = 'loading-bar';
bar.dataset.test = 'loading-bar';
bar.setAttribute('aria-hidden', 'true');

let pending = 0;
let delay = null;

const start = () => {
    if (++pending > 1) return;

    delay = setTimeout(() => {
        if (reducedMotion.matches) return;

        // On <html>, so it stays when wire:navigate replaces <body>.
        if (!bar.isConnected) document.documentElement.append(bar);

        bar.classList.remove('is-loading', 'is-done');
        void bar.offsetWidth;
        bar.classList.add('is-loading');
    }, DELAY_MS);
};

const finish = () => {
    if (pending === 0 || --pending > 0) return;

    clearTimeout(delay);

    if (bar.classList.contains('is-loading')) {
        bar.classList.replace('is-loading', 'is-done');
    }
};

let navigation = null;

const navigationDone = () => {
    if (navigation === null) return;

    clearTimeout(navigation);
    navigation = null;
    finish();
};

document.addEventListener('alpine:navigate', () => {
    if (navigation === null) start();
    clearTimeout(navigation);
    // A page that never arrives (offline) must not leave the bar running.
    navigation = setTimeout(navigationDone, 30000);
});

document.addEventListener('livewire:navigated', navigationDone);
window.addEventListener('offline', navigationDone);

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptMessage(({ onFinish, onCancel, onError, onFailure }) => {
        let done = false;
        const once = () => {
            if (done) return;
            done = true;
            finish();
        };

        start();
        onFinish(once);
        onCancel(once);
        onError(once);
        onFailure(once);
    });
});
