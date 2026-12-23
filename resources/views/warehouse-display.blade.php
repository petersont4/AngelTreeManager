{{-- A full-screen page for a TV. Needs $families and $time from WarehouseDisplayController, and the $colors of the site. --}}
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

        header { display: flex; align-items: center; gap: 3vh; padding: 1vh 3vh; font-size: 4vh; font-weight: bold; color: #fff; background: {{ $colors[600] }}; }
        header h1 { flex: 1; margin: 0; font-size: inherit; }
        header button { padding: .5vh 2vh; font: inherit; font-size: 2.5vh; color: #fff; background: none; border: 2px solid #fff; border-radius: 1vh; cursor: pointer; }

        #problem { padding: 1.5vh 3vh; font-size: 4vh; font-weight: bold; background: #fde047; }

        main { flex: 1; min-height: 0; display: grid; grid-template-columns: 3fr 1fr; }
        main > div { min-width: 0; min-height: 0; display: flex; flex-direction: column; padding: 2vh 3vh; }
        main > div + div { padding: 2vh; background: #f3f4f6; border-left: .5vh solid #d1d5db; }
        h2 { margin: 0; font-size: 5vh; line-height: 1.2; }

        /* As big as five digits can be in this column. Longer numbers are made smaller by the script. */
        #ready { height: 42vh; overflow: hidden; font-weight: bold; line-height: 42vh; white-space: nowrap; font-variant-numeric: tabular-nums; color: {{ $colors[600] }}; }
        #ready + h2 { margin-top: 1vh; padding-top: 1vh; border-top: .5vh solid #d1d5db; }

        /* The script sets the font size, and everything about a number is sized from it. */
        ul { flex: 1; min-height: 0; display: flex; flex-wrap: wrap; align-content: flex-start; gap: .15em; margin: 1vh 0 0; padding: 0; overflow: hidden; list-style: none; font-weight: bold; line-height: 1; font-variant-numeric: tabular-nums; font-kerning: none; }
        li { padding: .1em .2em; border: .04em solid #d1d5db; border-radius: .12em; background: #fff; }
        li.new { color: #fff; background: {{ $colors[600] }}; border-color: {{ $colors[600] }}; }
        .more { margin: 0; padding-top: 1vh; font-size: 4vh; font-weight: bold; }

        #ready.empty, ul.empty { font-weight: normal; font-size: 4vh !important; color: #4b5563; }
        ul.empty li { padding: 0; border: 0; background: none; }
    </style>
</head>
<body>
    <header>
        <h1>Warehouse</h1>
        <button type="button" id="full-screen">Full screen</button>
        <span id="time"></span>
    </header>
    <div id="problem" role="alert" hidden></div>
    <main>
        <div>
            <h2>Family ready</h2>
            <div id="ready" aria-live="polite"></div>
            <h2>Up next</h2>
            <ul id="up-next"></ul>
            <p class="more" hidden></p>
        </div>
        <div>
            <h2>Checked in</h2>
            <ul id="checked-in"></ul>
            <p class="more" hidden></p>
        </div>
    </main>
    <script>
        const secondsBetweenChecks = 3;
        const secondsToWait = 10;

        const problem = document.getElementById('problem');
        const fullScreen = document.getElementById('full-screen');
        const ready = document.getElementById('ready');

        let current = @json(['time' => $time, 'families' => $families]);

        function show() {
            document.getElementById('time').textContent = current.time;

            ready.textContent = current.families.ready ?? 'None';
            ready.classList.toggle('empty', current.families.ready === null);
            shrink(ready, 42, 10);

            // The sizes are percentages of the screen's height, from the biggest to the smallest that can still be read.
            showList(document.getElementById('up-next'), current.families.upNext, 18, 8);
            showList(document.getElementById('checked-in'), current.families.checkedIn.map((number) => ({ number })), 9, 3.5);
        }

        function showList(list, families, biggest, smallest) {
            const more = list.nextElementSibling;
            const shown = families.length > 0 ? families : [{ number: 'None' }];

            list.classList.toggle('empty', families.length === 0);
            more.hidden = true;

            list.replaceChildren(...shown.map((family) => {
                const item = document.createElement('li');
                item.textContent = family.number;
                item.classList.toggle('new', family.isNew ?? false);

                return item;
            }));

            shrink(list, biggest, smallest);

            // If they do not all fit at the smallest size, count the rest.
            for (let left = 1; isTooBig(list) && list.children.length > 1; left++) {
                list.lastElementChild.remove();
                more.textContent = `+ ${left} more`;
                more.hidden = false;
            }
        }

        const isTooBig = (box) => box.scrollHeight > box.clientHeight || box.scrollWidth > box.clientWidth;

        // Make the numbers as big as their part of the screen allows.
        function shrink(box, biggest, smallest) {
            let size = biggest;
            box.style.fontSize = `${size}vh`;

            while (isTooBig(box) && size > smallest) {
                size -= 0.5;
                box.style.fontSize = `${size}vh`;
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
                    current.families = { ready: null, upNext: [], checkedIn: [] };
                } else if (! response.ok) {
                    throw new Error(`The server answered ${response.status}`);
                } else {
                    current = await response.json();
                    showProblem('');
                }
            } catch {
                showProblem(`Not connected. These numbers are from ${current.time}. Trying again.`);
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
