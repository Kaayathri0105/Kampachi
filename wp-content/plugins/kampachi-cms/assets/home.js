(function () {
    'use strict';

    const mobile = window.matchMedia('(max-width: 767px)');

    function floatingVideoPlayer(hero, resumeVisibleVideo) {
        const player = hero.nextElementSibling;
        if (!player?.matches('[data-kc-home-player]') || !('IntersectionObserver' in window)) return null;

        const placeholder = document.createElement('div');
        placeholder.setAttribute('aria-hidden', 'true');
        let activeVideo;
        let docked;
        let swipeStart = null;
        let aboveViewport = false;
        let dismissed = false;
        let playWhenVisible = true;

        player.style.touchAction = 'pan-y pinch-zoom';
        document.body.append(player);

        function move(video, parent, before = null) {
            const playing = !video.paused;
            if (parent.moveBefore) {
                parent.moveBefore(video, before);
            } else {
                parent.insertBefore(video, before);
            }
            if (playing) {
                window.requestAnimationFrame(() => {
                    if (video.parentNode === parent && video.paused && !document.hidden) {
                        video.play().catch(() => {});
                    }
                });
            }
        }

        function restore() {
            if (!docked) return;

            docked.controls = false;
            move(docked, placeholder.parentNode, placeholder);
            placeholder.remove();
            player.hidden = true;
            docked = null;
            swipeStart = null;
        }

        function update() {
            if (docked && (docked !== activeVideo || !aboveViewport)) restore();
            if (!activeVideo || !aboveViewport || dismissed || docked) return;

            const { videoWidth, videoHeight } = activeVideo;
            placeholder.style.aspectRatio = videoWidth && videoHeight ? `${videoWidth} / ${videoHeight}` : '16 / 9';
            activeVideo.before(placeholder);
            docked = activeVideo;
            player.hidden = false;
            move(docked, player);
            docked.controls = true;
        }

        new IntersectionObserver(([entry]) => {
            aboveViewport = !entry.isIntersecting && entry.boundingClientRect.bottom <= 0;
            update();

            if (entry.isIntersecting && playWhenVisible) {
                playWhenVisible = false;
                resumeVisibleVideo();
            } else if (aboveViewport && dismissed && activeVideo && !activeVideo.paused) {
                playWhenVisible = true;
                activeVideo.pause();
            }
        }).observe(hero);

        function dismiss() {
            dismissed = true;
            playWhenVisible = true;
            docked?.pause();
            restore();
        }

        player.querySelector('[data-kc-home-player-close]').addEventListener('click', dismiss);

        player.addEventListener('touchstart', (event) => {
            swipeStart = null;
            if (!docked || event.target !== docked || event.touches.length !== 1 || document.fullscreenElement) return;

            const touch = event.touches[0];
            const bounds = player.getBoundingClientRect();
            // Keep swipe handling above the native playback controls.
            if (touch.clientY <= bounds.top + bounds.height * 0.6) swipeStart = touch;
        }, { passive: true });

        player.addEventListener('touchcancel', () => {
            swipeStart = null;
        }, { passive: true });

        player.addEventListener('touchend', (event) => {
            const from = swipeStart;
            const to = event.changedTouches[0];
            swipeStart = null;
            if (!docked || !from || !to || to.identifier !== from.identifier) return;

            const distanceX = Math.abs(to.clientX - from.clientX);
            const distanceY = Math.abs(to.clientY - from.clientY);
            if (distanceX < 44 || distanceX < distanceY * 1.5) return;

            if (event.cancelable) event.preventDefault();
            dismiss();
        }, { passive: false });

        return {
            setVideo(video) {
                activeVideo = video;
                if (video && dismissed && aboveViewport) playWhenVisible = true;
                update();
            },
            isSuspended: () => dismissed && aboveViewport
        };
    }

    document.querySelectorAll('[data-kc-home-hero]').forEach(function (hero) {
        const slides = Array.from(hero.querySelectorAll('[data-kc-hero-slide]'));
        if (!slides.length) return;

        const videos = slides.map(slide => slide.querySelector('video'));
        const controls = hero.querySelector('.kc-home-hero-controls');
        const sound = hero.querySelector('[data-kc-hero-sound]');
        const count = hero.querySelector('[data-kc-hero-count]');
        const previous = hero.querySelector('[data-kc-hero-prev]');
        const next = hero.querySelector('[data-kc-hero-next]');
        const enlarge = hero.querySelector('[data-kc-hero-enlarge]');
        const viewer = hero.querySelector('[data-kc-hero-viewer]');
        const canShowViewer = enlarge && typeof viewer?.showModal === 'function';
        const imageDelay = Number(hero.dataset.kcHeroImageDelay) || 7500;
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const autoplayVideo = hero.hasAttribute('data-kc-hero-video-autoplay');
        const floatingVideo = floatingVideoPlayer(hero, resumeVisibleVideo);
        let index = 0;
        let timer;
        let muted = true;

        const formatCount = (value) => String(value).padStart(2, '0');

        function updateControls() {
            if (count) count.textContent = formatCount(index + 1) + ' / ' + formatCount(slides.length);
            if (sound) {
                sound.hidden = !videos[index];
                sound.dataset.muted = String(muted);
                sound.setAttribute('aria-label', muted ? 'Turn sound on' : 'Mute sound');
            }
            if (enlarge) enlarge.hidden = !canShowViewer || !mobile.matches || !slides[index].querySelector('.hero-cms-photo');
            if (controls) controls.hidden = slides.length === 1 && (!sound || sound.hidden) && (!enlarge || enlarge.hidden);
            floatingVideo?.setVideo(videos[index]);
        }

        function scheduleNext(delay = imageDelay) {
            window.clearTimeout(timer);
            if (slides.length > 1 && !motion.matches && !document.hidden && !viewer?.open
                && !slides[index].querySelector('[data-kc-hero-link]:focus')) {
                timer = window.setTimeout(() => showSlide(index + 1), delay);
            }
        }

        function resumeVisibleVideo() {
            if (!autoplayVideo || !videos[index]?.paused || document.hidden) return;

            muted = true;
            updateControls();
            startActive();
        }

        function startActive() {
            window.clearTimeout(timer);
            const activeIndex = index;
            const video = videos[activeIndex];
            if (document.hidden) return;
            if (!video) {
                scheduleNext();
                return;
            }
            if (floatingVideo?.isSuspended() || (motion.matches && !autoplayVideo)) return;

            if (autoplayVideo) video.playsInline = true;
            video.muted = muted;
            video.play().catch(() => {
                if (index !== activeIndex || document.hidden || (motion.matches && !autoplayVideo)) return;
                if (!muted) {
                    muted = true;
                    video.muted = true;
                    updateControls();
                    video.play().catch(() => {
                        if (index === activeIndex) scheduleNext();
                    });
                } else {
                    scheduleNext();
                }
            });
        }

        function showSlide(target) {
            const previousVideo = videos[index];
            if (previousVideo) {
                previousVideo.pause();
                previousVideo.currentTime = 0;
            }
            index = (target + slides.length) % slides.length;
            slides.forEach((slide, slideIndex) => {
                const active = slideIndex === index;
                slide.classList.toggle('is-active', active);
                slide.setAttribute('aria-hidden', String(!active));
                slide.toggleAttribute('inert', !active);
            });
            updateControls();
            startActive();
        }

        if (previous) previous.addEventListener('click', () => showSlide(index - 1));
        if (next) next.addEventListener('click', () => showSlide(index + 1));
        if (canShowViewer) {
            const media = viewer.querySelector('[data-kc-hero-viewer-media]');
            const zoom = viewer.querySelector('[data-kc-hero-zoom]');
            const photo = document.createElement('img');
            document.body.append(viewer);

            enlarge.addEventListener('click', () => {
                const activePhoto = slides[index].querySelector('.hero-cms-photo');
                if (!activePhoto || viewer.open) return;

                photo.src = activePhoto.currentSrc || activePhoto.src;
                photo.alt = activePhoto.alt || hero.getAttribute('aria-label') || '';
                media.append(photo);
                window.clearTimeout(timer);
                viewer.showModal();
            });

            zoom.addEventListener('click', () => {
                const zoomed = viewer.classList.toggle('is-zoomed');
                zoom.setAttribute('aria-pressed', String(zoomed));
                media.scrollTo((media.scrollWidth - media.clientWidth) / 2, (media.scrollHeight - media.clientHeight) / 2);
            });

            viewer.addEventListener('close', () => {
                viewer.classList.remove('is-zoomed');
                zoom.setAttribute('aria-pressed', 'false');
                photo.remove();
                scheduleNext();
            });

            mobile.addEventListener('change', () => {
                if (!mobile.matches && viewer.open) viewer.close();
                updateControls();
            });
        }
        hero.querySelectorAll('[data-kc-hero-link]').forEach(link => {
            link.addEventListener('focus', () => window.clearTimeout(timer));
            link.addEventListener('blur', () => scheduleNext());
        });
        if (slides.length > 1 && hero.hasAttribute('data-kc-hero-swipe')) {
            let swipeStart = null;
            hero.addEventListener('touchstart', (event) => {
                swipeStart = event.touches[0]?.clientX ?? null;
            }, { passive: true });
            hero.addEventListener('touchend', (event) => {
                const end = event.changedTouches[0]?.clientX;
                if (swipeStart !== null && end !== undefined && Math.abs(end - swipeStart) > 50) {
                    showSlide(index + (end < swipeStart ? 1 : -1));
                }
                swipeStart = null;
            }, { passive: true });
        }
        if (sound) {
            sound.addEventListener('click', () => {
                const activeIndex = index;
                const video = videos[activeIndex];
                if (!video) return;
                muted = !muted;
                video.muted = muted;
                updateControls();
                if (video.paused) {
                    window.clearTimeout(timer);
                    video.play().catch(() => {
                        if (index === activeIndex) scheduleNext();
                    });
                }
            });
        }

        videos.forEach((video, slideIndex) => {
            if (!video) return;

            video.addEventListener('ended', () => {
                if (slideIndex === index && slides.length > 1 && !motion.matches && !document.hidden) {
                    showSlide(index + 1);
                }
            });
            video.addEventListener('error', () => {
                if (slideIndex === index) scheduleNext(1000);
            }, true);
        });

        document.addEventListener('visibilitychange', () => {
            if (document.hidden && videos[index]) videos[index].pause();
            startActive();
        });
        motion.addEventListener('change', () => {
            if (motion.matches && !autoplayVideo && videos[index]) videos[index].pause();
            startActive();
        });

        updateControls();
        startActive();
    });
})();

(function () {
    'use strict';

    const mobile = window.matchMedia('(max-width: 620px)');
    const tablet = window.matchMedia('(max-width: 900px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    document.querySelectorAll('[data-kc-content-carousel]').forEach(carousel => {
        const track = carousel.querySelector('[data-kc-carousel-track]');
        if (!track) return;

        const items = [...track.children];
        const total = items.length;
        if (total < 2) return;

        const requested = Math.max(1, Number.parseInt(carousel.dataset.kcCarouselPerView, 10) || 1);
        const autoplay = Number.parseInt(carousel.dataset.kcCarouselAutoplay, 10);
        const label = carousel.getAttribute('aria-label');
        let start = 0;
        let visible = 0;
        let slideAnimation;
        let swipeStart = null;
        let autoplayTimer;

        const controls = document.createElement('div');
        controls.className = 'kc-home-post-controls';
        controls.setAttribute('role', 'group');
        controls.setAttribute('aria-label', label + ' navigation');

        function move(direction) {
            if (visible >= total) return;

            start = (start + direction + total) % total;
            renderView();
            restartAutoplay();

            if (carousel.hasAttribute('data-kc-carousel-slide') && !reducedMotion.matches && track.animate) {
                slideAnimation?.cancel();
                slideAnimation = track.animate(
                    [{ transform: `translateX(${direction * 20}px)`, opacity: 0.78 },
                        { transform: 'translateX(0)', opacity: 1 }],
                    { duration: 220, easing: 'ease-out' }
                );
            }
        }

        function arrow(direction, caption, glyph) {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-label', caption);
            if (track.id) button.setAttribute('aria-controls', track.id);
            button.textContent = glyph;
            button.addEventListener('click', () => move(direction));
            return button;
        }

        controls.append(arrow(-1, 'Previous item', '←'), arrow(1, 'Next item', '→'));
        track.before(controls);

        track.addEventListener('touchstart', (event) => {
            swipeStart = visible < total && event.touches.length === 1 ? event.touches[0] : null;
        }, { passive: true });

        track.addEventListener('touchcancel', () => {
            swipeStart = null;
        }, { passive: true });

        track.addEventListener('touchend', (event) => {
            const from = swipeStart;
            const to = event.changedTouches[0];
            swipeStart = null;
            if (!from || !to || from.identifier !== to.identifier || !event.cancelable) return;

            const dx = to.clientX - from.clientX;
            const dy = to.clientY - from.clientY;
            if (Math.abs(dx) < 40 || Math.abs(dx) <= Math.abs(dy)) return;

            // A swipe that starts on a link or disclosure must not activate it.
            event.preventDefault();
            move(dx < 0 ? 1 : -1);
        }, { passive: false });

        function renderView() {
            visible = Math.min(total, requested, mobile.matches ? 1 : tablet.matches ? 2 : total);
            if (visible === total) start = 0;

            const nextItems = [];
            items.forEach((item, index) => {
                const offset = (index - start + total) % total;
                item.hidden = offset >= visible;
                if (!item.hidden) nextItems[offset] = item;
            });
            track.append(...nextItems);
            track.style.setProperty('--kc-carousel-columns', Math.min(visible, 3));
            track.toggleAttribute('data-kc-carousel-multiple', visible > 1);
            controls.hidden = visible === total;
        }

        function restartAutoplay() {
            if (!(autoplay > 0)) return;

            window.clearInterval(autoplayTimer);
            autoplayTimer = window.setInterval(() => {
                if (visible >= total || reducedMotion.matches || document.hidden || swipeStart
                    || carousel.matches(':hover, :focus-within')) return;

                start = (start + 1) % total;
                renderView();
            }, autoplay);
        }

        renderView();
        mobile.addEventListener('change', renderView);
        tablet.addEventListener('change', renderView);
        restartAutoplay();
    });
})();
