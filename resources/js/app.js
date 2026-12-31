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
    const content = hero.querySelector('.hero-scroll-content');
    const video = hero.querySelector('video');
    const scrollCue = hero.querySelector('[data-hero-scroll-cue]');
    const reveals = hero.querySelectorAll('[data-hero-reveal]');
    const navigation = document.querySelector('[data-store-navigation]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let frame = null;
    let targetTime = 0;
    let videoReady = false;
    let videoFailed = false;
    let videoRequested = false;
    let videoUnlocked = false;
    let videoUrl = null;
    const videoDownload = new AbortController();

    if (navigation) {
        navigation.classList.add('home-scroll-navigation');
    }

    function resetHero() {
        hero.classList.remove('hero-scroll-active');
        content.style.removeProperty('transform');
        scrollCue.style.removeProperty('opacity');
        reveals.forEach((element) => {
            element.style.removeProperty('opacity');
            element.style.removeProperty('transform');
            element.style.removeProperty('pointer-events');
        });
    }

    async function loadVideo() {
        videoRequested = true;

        try {
            // A fully downloaded file makes every seek instant and does not depend on range requests.
            const response = await fetch(video.dataset.src, { signal: videoDownload.signal });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const file = await response.blob();

            if (videoDownload.signal.aborted) {
                return;
            }

            videoUrl = URL.createObjectURL(file);
            video.src = videoUrl;
        } catch {
            if (videoDownload.signal.aborted) {
                return;
            }

            video.src = video.dataset.src;
        }

        video.load();
        unlockVideo();
    }

    // iOS ignores preload and paints no frames until playback has started once.
    async function unlockVideo() {
        if (videoUnlocked || !video.hasAttribute('src')) {
            return;
        }

        video.muted = true;

        try {
            await video.play();
        } catch {
            // Low Power Mode blocks playback until the visitor touches the page, which retries this.
            return;
        }

        video.pause();

        if (!videoDownload.signal.aborted) {
            videoUnlocked = true;
            scheduleUpdate();
        }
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
        const stickyTop = isActive ? parseFloat(getComputedStyle(stage).top) || 0 : 0;
        const scrolled = stickyTop - bounds.top;

        if (navigation) {
            const fadeStart = isActive ? stickyTop + stageHeight : 0;
            const fadeDistance = Math.min(160, window.innerHeight * 0.25);
            let visibility = Math.max(0, Math.min(1, (fadeStart - bounds.bottom) / fadeDistance));

            if (reducedMotion.matches) {
                visibility = visibility > 0 ? 1 : 0;
            }

            navigation.style.setProperty('--home-nav-opacity', visibility);
            navigation.style.setProperty('--home-nav-offset', `${(visibility - 1) * 100}%`);
            navigation.style.setProperty('--home-nav-pointer', visibility > 0 ? 'auto' : 'none');
            document.documentElement.style.setProperty('--store-navigation-bottom', `${Math.max(0, navigation.getBoundingClientRect().bottom)}px`);
        }

        if (!isActive) {
            return;
        }

        scrollCue.style.opacity = Math.max(0, 1 - Math.max(0, scrolled) / 80);

        const distance = bounds.height - stageHeight;
        const progress = distance > 0 ? Math.max(0, Math.min(1, scrolled / distance)) : 0;

        if (videoReady) {
            targetTime = Math.min(progress * video.duration, Math.max(0, video.duration - 0.001));
            seekVideo();
        }

        // On short screens the content is taller than the stage, so it moves up once the buttons are visible.
        const visibleHeight = Math.min(stageHeight, window.innerHeight - stickyTop);
        const overflow = Math.max(0, content.offsetHeight - visibleHeight);
        const pan = Math.max(0, Math.min(1, (progress - 0.56) / 0.28));
        content.style.transform = overflow > 0 ? `translateY(${-overflow * pan}px)` : '';

        const isMobile = window.innerWidth < 640;
        const zoomStrength = isMobile ? 0.1 : 0.35;

        reveals.forEach((element) => {
            const start = Number((isMobile && element.dataset.heroRevealMobile) || element.dataset.heroReveal);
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

        if (videoFailed || reducedMotion.matches) {
            scheduleUpdate();

            return;
        }

        hero.classList.add('hero-scroll-active');
        scheduleUpdate();

        if (!videoRequested) {
            loadVideo();
        }
    }

    function handleLoadedData() {
        if (!Number.isFinite(video.duration) || video.duration <= 0) {
            handleVideoError();

            return;
        }

        videoReady = true;
        video.classList.add('hero-scroll-video-ready');
        scheduleUpdate();
    }

    function handleVideoError() {
        videoReady = false;
        videoFailed = true;
        updateMotion();
        console.error('No se pudo cargar el vídeo del hero.', video.error);
    }

    video.addEventListener('loadeddata', handleLoadedData);
    video.addEventListener('error', handleVideoError);
    video.addEventListener('seeked', seekVideo);
    const navigationObserver = navigation ? new ResizeObserver(scheduleUpdate) : null;
    navigationObserver?.observe(navigation);
    navigation?.addEventListener('focusin', scheduleUpdate);
    navigation?.addEventListener('focusout', scheduleUpdate);
    window.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', scheduleUpdate);
    window.addEventListener('touchend', unlockVideo, { passive: true });
    window.addEventListener('click', unlockVideo);
    reducedMotion.addEventListener('change', updateMotion);

    cleanupHero = () => {
        video.removeEventListener('loadeddata', handleLoadedData);
        video.removeEventListener('error', handleVideoError);
        video.removeEventListener('seeked', seekVideo);
        navigationObserver?.disconnect();
        navigation?.removeEventListener('focusin', scheduleUpdate);
        navigation?.removeEventListener('focusout', scheduleUpdate);
        window.removeEventListener('scroll', scheduleUpdate);
        window.removeEventListener('resize', scheduleUpdate);
        window.removeEventListener('touchend', unlockVideo);
        window.removeEventListener('click', unlockVideo);
        reducedMotion.removeEventListener('change', updateMotion);

        if (frame !== null) {
            cancelAnimationFrame(frame);
        }

        resetHero();
        videoDownload.abort();
        video.classList.remove('hero-scroll-video-ready');
        video.removeAttribute('src');
        video.load();

        if (videoUrl) {
            URL.revokeObjectURL(videoUrl);
        }

        if (navigation) {
            navigation.classList.remove('home-scroll-navigation');
            navigation.style.removeProperty('--home-nav-opacity');
            navigation.style.removeProperty('--home-nav-offset');
            navigation.style.removeProperty('--home-nav-pointer');
            document.documentElement.style.removeProperty('--store-navigation-bottom');
        }

        activeHero = null;
        cleanupHero = () => {};
    };

    updateMotion();
}

function showPage() {
    initializeScrollHero();
    document.documentElement.removeAttribute('data-page-loading');
}

document.addEventListener('livewire:navigate', (event) => {
    if (!event.detail.cached) {
        document.documentElement.setAttribute('data-page-loading', 'navigating');
    }
});
document.addEventListener('livewire:navigating', (event) => {
    cleanupHero();
    // Livewire caches the outgoing HTML for the back button, so it must not keep the loading state.
    document.documentElement.removeAttribute('data-page-loading');
    event.detail.onSwap(showPage);
});
document.addEventListener('livewire:navigated', showPage);
document.addEventListener('submit', (event) => {
    // Livewire forms are prevented; only native submissions leave the page.
    if (!event.defaultPrevented) {
        document.documentElement.setAttribute('data-page-loading', 'navigating');
    }
});
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        showPage();
    }
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showPage, { once: true });
} else {
    showPage();
}
