(() => {
    const slides = Array.from(document.querySelectorAll('.login-slide'));
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    if (slides.length < 2 || reducedMotion.matches) return;

    let activeIndex = 0;

    window.setInterval(() => {
        if (document.hidden || reducedMotion.matches) return;

        slides[activeIndex].classList.remove('is-active');
        activeIndex = (activeIndex + 1) % slides.length;
        slides[activeIndex].classList.add('is-active');
    }, 6500);
})();
