{{-- A full-screen page for a TV. Needs $bags and $time from WarehouseDisplayController, and the $colors of the site. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Warehouse display</title>
    <style>
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { display: flex; flex-direction: column; height: 100vh; margin: 0; overflow: hidden; font-family: Arial, Helvetica, sans-serif; color: #111827; background: #fff; }

        header { display: flex; align-items: center; gap: 3vh; padding: 1.5vh 3vh; font-size: 5vh; font-weight: bold; color: #fff; background: {{ $colors[600] }}; }
        header h1 { flex: 1; margin: 0; font-size: inherit; }
        header button { padding: 1vh 2vh; font: inherit; font-size: 2.5vh; color: #fff; background: none; border: 2px solid #fff; border-radius: 1vh; cursor: pointer; }

        #problem { padding: 1.5vh 3vh; font-size: 4vh; font-weight: bold; background: #fde047; }

        /* The script sets the font size, and everything about a bag is sized from it. */
        #bags { flex: 1; min-height: 0; display: flex; flex-wrap: wrap; align-content: flex-start; gap: .15em; margin: 0; padding: 2vh 3vh; overflow: hidden; list-style: none; font-weight: bold; line-height: 1; font-variant-numeric: tabular-nums; font-kerning: none; }
        #bags li { padding: .1em .2em; border: .04em solid #d1d5db; border-radius: .12em; }
        #bags li.new { color: #fff; background: {{ $colors[600] }}; border-color: {{ $colors[600] }}; }

        /* Below the number, for a bag that nobody marked as ready. */
        #bags li small { display: block; margin-top: .3em; padding: .15em 0; font-size: .25em; text-align: center; color: #111827; background: #fde047; border-radius: .3em; }

        #empty { flex: 1; display: grid; place-content: center; margin: 0; padding: 3vh; font-size: 8vh; text-align: center; color: #4b5563; }
        #more { margin: 0; padding: 1vh 3vh 2vh; font-size: 5vh; font-weight: bold; }
    </style>
</head>
<body>
    <header>
        <h1>Bags to get</h1>
        <button type="button" id="full-screen">Full screen</button>
        <span id="time"></span>
    </header>
    <div id="problem" role="alert" hidden></div>
    <ul id="bags" aria-live="polite"></ul>
    <p id="empty" hidden>No bags to get right now</p>
    <p id="more" hidden></p>
    <script>
        const secondsBetweenChecks = 3;
        const secondsToWait = 10;
        const biggest = 30; // Percent of the screen's height.
        const smallest = 10; // Still readable from across the room.

        const list = document.getElementById('bags');
        const more = document.getElementById('more');
        const problem = document.getElementById('problem');
        const fullScreen = document.getElementById('full-screen');

        let current = @json(['time' => $time, 'bags' => $bags]);

        function show() {
            document.getElementById('time').textContent = current.time;
            document.getElementById('empty').hidden = current.bags.length > 0;
            list.hidden = current.bags.length === 0;
            more.hidden = true;

            list.replaceChildren(...current.bags.map((bag) => {
                const item = document.createElement('li');
                item.textContent = bag.number;
                item.classList.toggle('new', bag.isNew);

                if (! bag.isReady) {
                    const label = document.createElement('small');
                    label.textContent = 'Not ready';
                    item.append(label);
                }

                return item;
            }));

            fit();
        }

        const isTooBig = () => list.scrollHeight > list.clientHeight || list.scrollWidth > list.clientWidth;

        // Make the numbers as big as the screen allows. If they do not all fit at the smallest size, count the rest.
        function fit() {
            let size = biggest;
            list.style.fontSize = `${size}vh`;

            while (isTooBig() && size > smallest) {
                size -= 0.5;
                list.style.fontSize = `${size}vh`;
            }

            let left = 0;

            while (isTooBig() && list.children.length > 1) {
                list.lastElementChild.remove();
                left++;
                more.textContent = `+ ${left} more`;
                more.hidden = false;
            }
        }

        function showProblem(text) {
            problem.textContent = text;
            problem.hidden = text === '';
        }

        async function check() {
            try {
                const response = await fetch(location.href, {
                    headers: { Accept: 'application/json' },
                    signal: AbortSignal.timeout(secondsToWait * 1000),
                });

                if (response.status === 401) {
                    // Logged out. Loading the page again leads to the login page, and back here afterwards.
                    location.reload();

                    return;
                }

                if (response.status === 403) {
                    showProblem('This account can no longer see the warehouse display.');
                    current.bags = [];
                } else if (! response.ok) {
                    throw new Error(`The server answered ${response.status}`);
                } else {
                    current = await response.json();
                    showProblem('');
                }
            } catch {
                showProblem(`Not connected. This list is from ${current.time}. Trying again.`);
            }

            show();
            setTimeout(check, secondsBetweenChecks * 1000);
        }

        // Browsers only allow full screen after a click.
        fullScreen.hidden = ! document.fullscreenEnabled;
        fullScreen.addEventListener('click', () => document.documentElement.requestFullscreen());
        document.addEventListener('fullscreenchange', () => fullScreen.hidden = document.fullscreenElement !== null);

        // Keep the screen from going to sleep. Browsers allow this only over HTTPS, and drop it when the page is hidden.
        const stayAwake = () => document.visibilityState === 'visible' && navigator.wakeLock?.request('screen').catch(() => {});
        document.addEventListener('visibilitychange', stayAwake);
        stayAwake();

        window.addEventListener('resize', show);
        show();
        setTimeout(check, secondsBetweenChecks * 1000);
    </script>
</body>
</html>
