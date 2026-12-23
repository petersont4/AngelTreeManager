{{--
    A looping video with the called households in a strip beside it, the newest call on top. Without a video,
    the households fill the screen. Needs the data from WaitingRoomDisplayController.
--}}
<x-display title="Waiting room display" heading="Now calling" :$data :empty="[]" :$colors>
    <x-slot:styles>
        /* The video covers the left of the screen, and everything else moves into the strip on the right. */
        video { display: none; position: fixed; top: 0; left: 0; width: calc(100vw - 44vh); height: 100vh; background: #000; }
        .has-video video { display: block; }
        .has-video header, .has-video #problem, .has-video main { margin-left: calc(100vw - 44vh); }
        .has-video header { flex-wrap: wrap; gap: 1vh; padding: 1vh 2vh; }
        .has-video header button { order: 1; width: 100%; }
        .has-video #problem { padding: 1.5vh 2vh; font-size: 2.5vh; }

        main { display: flex; flex-direction: column; }
        #called { margin: 0; padding: 3vh; align-content: safe center; justify-content: safe center; align-items: center; }
        #called.empty { font-size: 7vh !important; }
        .has-video #called { gap: 1.5vh; padding: 2vh; align-content: flex-start; }
        .has-video #called.empty { font-size: 4vh !important; }
        .has-video li { width: 100%; }

        #loading { order: 1; margin: 0; padding: 1vh 3vh; font-size: 2.5vh; color: #4b5563; }

        /* The name is as wide as the number below it, on two lines if it can be. The script makes long ones smaller. */
        #called li { text-align: center; }
        #called span { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; width: 0; min-width: 100%; margin-bottom: .1em; overflow: hidden; font-size: .5em; line-height: 1.15; }

        /* A household that was just called slowly fades between two shades, to catch their eye. */
        li.new { animation: just-called 2s ease-in-out infinite; }
        @keyframes just-called { 50% { background: {{ $colors[400] }}; border-color: {{ $colors[400] }}; } }
    </x-slot>

    <video playsinline></video>
    <p id="loading" hidden></p>
    <ul id="called" aria-live="polite"></ul>

    <x-slot:script>
        const secondsBeforeRetry = 60;

        const called = document.getElementById('called');
        const video = document.querySelector('video');
        const failed = new Set();
        const loading = document.getElementById('loading');
        let playing = null;
        let saved = null;

        function show() {
            chooseVideo();

            // The sizes are percentages of the screen's height. The oldest calls drop off when there is no more room.
            if (playing) {
                showList(called, current.households, 8.5, 8.5, 'Please wait to be called.');
            } else {
                showList(called, current.households, 40, 14, 'Please wait to be called.');
            }

            // The list is made again on every check, so pick up the fading where it was.
            called.querySelectorAll('.new').forEach((item) => item.style.animationDelay = `-${Date.now() % 2000}ms`);
        }

        // The videos are saved on this TV first, so they are not downloaded again each time they play.
        import(@js(asset('js/saved-videos.js').'?v='.filemtime(public_path('js/saved-videos.js')))).then(({ SavedVideos }) => {
            saved = new SavedVideos(draw);
            draw();
        });

        const playable = () => current.videos.filter((url) => saved?.sources.has(url) && ! failed.has(url));

        // Keep playing what is on, unless it was deleted.
        function chooseVideo() {
            if (! playable().includes(playing)) {
                play(playable()[0] ?? null);
            }

            saved?.update(current.videos);

            document.body.classList.toggle('has-video', playing !== null);
            loading.hidden = playing !== null || ! saved?.progress;
            loading.textContent = `Loading the video: ${Math.round((saved?.progress ?? 0) * 100)}%`;
        }

        function play(url) {
            if (url === null) {
                video.removeAttribute('src');
                video.load();
            } else if (url === playing) {
                video.currentTime = 0;
            } else {
                video.src = saved.sources.get(url);
            }

            playing = url;

            if (url !== null) {
                // Browsers may refuse sound until someone clicks the page. Play without it until then.
                video.play().catch((error) => {
                    if (error.name === 'NotAllowedError') {
                        video.muted = true;
                        video.play().catch(() => {});
                    }
                });
            }
        }

        video.addEventListener('ended', () => {
            const videos = playable();

            play(videos[(videos.indexOf(playing) + 1) % videos.length] ?? null);
        });

        // A video that can't be loaded or played is skipped for a while. With none left, the households fill the screen.
        video.addEventListener('error', () => {
            if (playing === null) {
                return;
            }

            const url = playing;
            failed.add(url);
            saved.checkAgain(url);
            setTimeout(() => failed.delete(url), secondsBeforeRetry * 1000);
            draw();
        });

        // The click on "Full screen" also turns the sound on.
        document.addEventListener('click', () => {
            video.muted = false;

            // Ask the browser not to delete the saved videos when the drive fills up.
            navigator.storage?.persist?.();
        });
    </x-slot>
</x-display>
