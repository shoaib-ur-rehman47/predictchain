import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

/**
 * Fly-to-cart: Livewire dispatches `cart-added` (window event) with the
 * source image URL and the click coordinates. We clone the image, fix it
 * over the click point, and animate it toward #cart-button. The animation
 * itself lives in app.css (`--animate-fly`); the delta is set here so the
 * flight path is real, not a canned diagonal.
 */
window.addEventListener('cart-added', (event) => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const target = document.querySelector('#cart-button');
    const detail = event.detail ?? {};
    if (!target || !detail.image) return;

    const from = { x: detail.x ?? window.innerWidth - 60, y: detail.y ?? window.innerHeight - 80 };
    const to = target.getBoundingClientRect();

    const ghost = document.createElement('img');
    ghost.src = detail.image;
    ghost.alt = '';
    ghost.setAttribute('aria-hidden', 'true');
    ghost.style.cssText = [
        'position:fixed',
        `left:${from.x - 40}px`,
        `top:${from.y - 40}px`,
        'width:80px',
        'height:80px',
        'object-fit:cover',
        'border:3px solid #1c1a17',
        'z-index:9999',
        'pointer-events:none',
        `--fly-x:${to.left + to.width / 2 - from.x}px`,
        `--fly-y:${to.top + to.height / 2 - from.y}px`,
    ].join(';');
    ghost.classList.add('animate-fly');
    document.body.appendChild(ghost);
    ghost.addEventListener('animationend', () => ghost.remove(), { once: true });

    // Bump the cart button so the arrival reads.
    target.classList.remove('animate-pop');
    void target.offsetWidth;
    target.classList.add('animate-pop');
});

/**
 * Rotate view (item detail): a row of angle frames the customer drags
 * or taps through. No 3D library — plain pointer math over the frames
 * rendered by the ItemCustomizer component.
 */
window.predictchainRotate = (frameCount) => ({
    index: 0,
    count: frameCount,
    startX: null,
    next() { this.index = (this.index + 1) % this.count; },
    prev() { this.index = (this.index - 1 + this.count) % this.count; },
    onPointerDown(e) { this.startX = e.clientX; },
    onPointerUp(e) {
        if (this.startX === null) return;
        const dx = e.clientX - this.startX;
        if (dx > 30) this.prev();
        if (dx < -30) this.next();
        this.startX = null;
    },
});

/**
 * Mobile nav + cart drawer helpers that do not need Livewire.
 */
window.predictchainNav = () => ({
    open: false,
    toggle() { this.open = !this.open; },
    close() { this.open = false; },
});

/**
 * Admin edit forms: Livewire dispatches `scroll-to-edit-form` after loading
 * a record into its form (item edit, branch select). Glide to the form and
 * focus its first field so the loaded values are what the admin sees.
 */
window.addEventListener('scroll-to-edit-form', (event) => {
    const detail = event.detail ?? {};
    const scroll = () => document.getElementById(detail.id)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (!detail.id) return;
    // The target may be a panel this same click just rendered.
    if (document.getElementById(detail.id)) scroll();
    else setTimeout(scroll, 80);
    if (detail.focus) {
        document.getElementById(detail.focus)?.focus({ preventScroll: true });
    }
});
