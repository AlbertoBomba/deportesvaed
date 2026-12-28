let activeHero = null;
let cleanupHero = () => {};

function initializeScrollHero() {
    const hero = document.querySelector('[data-scroll-hero]');

    if (hero === activeHero) {
        return;
    }

    cleanupHero();
    activeHero = hero;

    if (!hero) {
        return;
    }

    const stage = hero.querySelector('.hero-scroll-stage');
    const video = hero.querySelector('video');
    const scrollCue = hero.querySelector('[data-hero-scroll-cue]');
    const reveals = hero.querySelectorAll('[data-hero-reveal]');
    const navigation = document.querySelector('[data-store-navigation]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let frame = null;
    let targetTime = 0;
    let videoReady = video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA;

    if (navigation) {
        navigation.classList.add('home-scroll-navigation');
    }

    function resetHero() {
        hero.classList.remove('hero-scroll-active');
        hero.style.removeProperty('--hero-stage-height');
        hero.style.removeProperty('--hero-sticky-top');
        scrollCue.style.removeProperty('opacity');
        reveals.forEach((element) => {
            element.style.removeProperty('opacity');
            element.style.removeProperty('transform');
            element.style.removeProperty('pointer-events');
        });
    }

    function seekVideo() {
        if (!videoReady || video.seeking || !hero.classList.contains('hero-scroll-active')) {
            return;
        }

        if (Math.abs(video.currentTime - targetTime) > 0.01) {
            video.currentTime = targetTime;
        }
    }

    function updateHero() {
        frame = null;
        const bounds = hero.getBoundingClientRect();
        const stageHeight = stage.getBoundingClientRect().height;
        const isActive = hero.classList.contains('hero-scroll-active');

        if (navigation) {
            const fadeStart = isActive ? Math.min(stageHeight, window.innerHeight) : 0;
            const fadeDistance = Math.min(160, window.innerHeight * 0.25);
            let visibility = Math.max(0, Math.min(1, (fadeStart - bounds.bottom) / fadeDistance));

            if (reducedMotion.matches) {
                visibility = visibility > 0 ? 1 : 0;
            }

            navigation.style.setProperty('--home-nav-opacity', visibility);
            navigation.style.setProperty('--home-nav-offset', `${(visibility - 1) * 100}%`);
            navigation.style.setProperty('--home-nav-pointer', visibility > 0 ? 'auto' : 'none');
        }

        if (!isActive) {
            return;
        }

        scrollCue.style.opacity = Math.max(0, 1 - Math.max(0, -bounds.top) / 80);

        const stickyTop = Math.min(0, window.innerHeight - stageHeight);
        const distance = bounds.height - stageHeight;
        const progress = distance > 0 ? Math.max(0, Math.min(1, (stickyTop - bounds.top) / distance)) : 0;
        targetTime = Math.min(progress * video.duration, Math.max(0, video.duration - 0.001));
        seekVideo();

        const zoomStrength = window.innerWidth < 640 ? 0.1 : 0.35;

        reveals.forEach((element) => {
            const start = Number(element.dataset.heroReveal);
            const revealProgress = Math.max(0, Math.min(1, (progress - start) / 0.14));
            const visibility = Math.min(1, revealProgress / 0.35);
            const scale = 1 + zoomStrength * Math.sin(Math.PI * revealProgress);
            element.style.opacity = visibility;
            element.style.transform = `scale(${scale})`;
            element.style.pointerEvents = visibility >= 0.5 ? 'auto' : 'none';
        });
    }

    function scheduleUpdate() {
        if (frame === null) {
            frame = requestAnimationFrame(updateHero);
        }
    }

    function updateMotion() {
        resetHero();

        if (!videoReady || reducedMotion.matches || !Number.isFinite(video.duration) || video.duration <= 0) {
            scheduleUpdate();

            return;
        }

        hero.classList.add('hero-scroll-active');
        const stageHeight = stage.getBoundingClientRect().height;

        if (stageHeight > window.innerHeight) {
            resetHero();
            scheduleUpdate();

            return;
        }

        hero.style.setProperty('--hero-stage-height', `${stageHeight}px`);
        hero.style.setProperty('--hero-sticky-top', `${Math.min(0, window.innerHeight - stageHeight)}px`);
        scheduleUpdate();
    }

    function handleLoadedData() {
        videoReady = true;
        updateMotion();
    }

    function handleVideoError() {
        videoReady = false;
        resetHero();
        scheduleUpdate();
        console.error('No se pudo cargar el vídeo del hero.', video.error);
    }

    video.addEventListener('loadeddata', handleLoadedData);
    video.addEventListener('error', handleVideoError);
    video.addEventListener('seeked', seekVideo);
    window.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', updateMotion);
    reducedMotion.addEventListener('change', updateMotion);

    cleanupHero = () => {
        video.removeEventListener('loadeddata', handleLoadedData);
        video.removeEventListener('error', handleVideoError);
        video.removeEventListener('seeked', seekVideo);
        window.removeEventListener('scroll', scheduleUpdate);
        window.removeEventListener('resize', updateMotion);
        reducedMotion.removeEventListener('change', updateMotion);

        if (frame !== null) {
            cancelAnimationFrame(frame);
        }

        resetHero();

        if (navigation) {
            navigation.classList.remove('home-scroll-navigation');
            navigation.style.removeProperty('--home-nav-opacity');
            navigation.style.removeProperty('--home-nav-offset');
            navigation.style.removeProperty('--home-nav-pointer');
        }

        activeHero = null;
        cleanupHero = () => {};
    };

    if (video.error) {
        handleVideoError();
    } else {
        updateMotion();
    }
}

document.addEventListener('livewire:navigating', () => cleanupHero());
document.addEventListener('livewire:navigated', initializeScrollHero);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeScrollHero, { once: true });
} else {
    initializeScrollHero();
}
