{{--
    The frame of a full-screen page for a TV, shared by the warehouse and the waiting room. It asks the
    server for new numbers every few seconds, says so when it can't, and has the full screen button.

    Each page adds its own styles, its own parts, and a script with a show() function that puts
    current.households on the screen. $data comes from a DisplayController, and $empty is what its
    households look like with nobody there.
--}}
@props(['title', 'heading', 'data', 'empty', 'colors', 'styles', 'script'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { display: flex; flex-direction: column; height: 100vh; margin: 0; overflow: hidden; font-family: Arial, Helvetica, sans-serif; color: #111827; background: #fff; }

        header { display: flex; align-items: center; gap: 3vh; padding: 1vh 3vh; font-size: 4vh; font-weight: bold; color: #fff; background: {{ $colors[600] }}; }
        header h1 { flex: 1; margin: 0; font-size: inherit; }
        header button { padding: .5vh 2vh; font: inherit; font-size: 2.5vh; color: #fff; background: none; border: 2px solid #fff; border-radius: 1vh; cursor: pointer; }

        #problem { padding: 1.5vh 3vh; font-size: 4vh; font-weight: bold; background: #fde047; }

        main { flex: 1; min-height: 0; }

        /* The script sets the font size, and everything about a number is sized from it. */
        ul { flex: 1; min-height: 0; display: flex; flex-wrap: wrap; align-content: flex-start; gap: .15em; margin: 1vh 0 0; padding: 0; overflow: hidden; list-style: none; font-weight: bold; line-height: 1; font-variant-numeric: tabular-nums; font-kerning: none; }
        li { padding: .1em .2em; border: .04em solid #d1d5db; border-radius: .12em; background: #fff; }
        li.new { color: #fff; background: {{ $colors[600] }}; border-color: {{ $colors[600] }}; }
        .more { margin: 0; padding-top: 1vh; font-size: 4vh; font-weight: bold; }

        ul.empty { font-weight: normal; font-size: 4vh !important; color: #4b5563; }
        ul.empty li { padding: 0; border: 0; background: none; }

        {{ $styles }}
    </style>
</head>
<body>
    <header>
        <h1>{{ $heading }}</h1>
        <button type="button" id="full-screen">Full screen</button>
        <span id="time"></span>
    </header>
    <div id="problem" role="alert" hidden></div>
    <main>
        {{ $slot }}
    </main>
    <script>
        const secondsBetweenChecks = 3;
        const secondsToWait = 10;

        const problem = document.getElementById('problem');
        const fullScreen = document.getElementById('full-screen');

        let current = @json($data);

        {{ $script }}

        function draw() {
            document.getElementById('time').textContent = current.time;
            show();
        }

        // Put the numbers in a list, without changing their size.
        function fillList(list, households, whenEmpty = 'None') {
            const shown = households.length > 0 ? households : [{ number: whenEmpty }];

            list.classList.toggle('empty', households.length === 0);
            list.replaceChildren(...shown.map((household) => {
                const item = document.createElement('li');
                item.textContent = household.number;
                item.classList.toggle('new', household.isNew ?? false);

                if (household.name) {
                    const name = document.createElement('span');
                    name.textContent = household.name;
                    item.prepend(name);
                }

                if (household.items) {
                    const items = document.createElement('small');
                    items.textContent = household.items;
                    item.append(items);
                }

                return item;
            }));
        }

        // Put the numbers in a list, as big as they can be with all of them on the screen.
        function showList(list, households, biggest, smallest, whenEmpty = 'None') {
            const more = list.nextElementSibling;
            if (more) {
                more.hidden = true;
            }

            fillList(list, households, whenEmpty);

            list.style.fontSize = `${biggest}vh`;
            list.querySelectorAll('span').forEach(fitName);
            shrink(list, biggest, smallest);

            // If they do not all fit at the smallest size, drop the last ones, and count them if the page has a place for that.
            for (let left = 1; isTooBig(list) && list.children.length > 1; left++) {
                list.lastElementChild.remove();

                if (more) {
                    more.textContent = `+ ${left} more`;
                    more.hidden = false;
                }
            }
        }

        // A name is sized from the number it goes with, so it still fits when the whole list shrinks.
        function fitName(name) {
            for (let size = 50; isTooBig(name) && size > 25; size -= 5) {
                name.style.fontSize = `${size}%`;
            }

            if (isTooBig(name)) {
                name.style.webkitLineClamp = 3;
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
                    showProblem('This account can no longer see this display.');
                    current.households = @json($empty);
                } else if (! response.ok) {
                    throw new Error(`The server answered ${response.status}`);
                } else {
                    current = await response.json();
                    showProblem('');
                }
            } catch {
                showProblem(`Not connected. This is from ${current.time}. Trying again.`);
            }

            draw();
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

        window.addEventListener('resize', draw);
        draw();
        setTimeout(check, secondsBetweenChecks * 1000);
    </script>
</body>
</html>
