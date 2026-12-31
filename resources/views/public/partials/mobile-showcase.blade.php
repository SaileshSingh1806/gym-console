<style>
    #mobile-showcase {
        background: #f5f5f7;
        color: #101012;
        font-family: Inter, system-ui, sans-serif;
        padding: clamp(60px, 7vw, 108px) 16px 0;
        text-align: center;
        overflow: clip;
    }
    #mobile-showcase h2 {
        font: 700 clamp(42px, 6vw, 92px)/1.05 Inter, system-ui, sans-serif;
        letter-spacing: -.065em;
        color: #050505;
        margin: 0;
        text-wrap: balance;
    }
    #mobile-showcase p {
        margin: 16px auto clamp(36px, 4vw, 64px);
        font-size: clamp(18px, 2vw, 28px);
        font-weight: 500;
        line-height: 1.3;
        letter-spacing: -.03em;
        color: #606064;
        text-wrap: balance;
    }
    .pocket-pair {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: clamp(22px, 3vw, 44px);
        max-width: 940px;
        margin: auto;
    }
    .pocket-pair figure { margin: 0; min-width: 0; container-type: inline-size; }
    .pocket-pair figcaption { font-size: clamp(21px, 2vw, 28px); font-weight: 700; margin-bottom: 16px; }
    .pocket-phone {
        box-sizing: border-box;
        background: white;
        color: #111;
        border: .56em solid #090909;
        border-radius: 3.25em 3.25em 0 0;
        border-bottom: none;
        box-shadow: 0 0 0 2px #dad9d5, 0 0 0 3px #787774, 0 14px 36px #0001;
        padding: .65em 1.25em 0;
        text-align: left;
        font: 500 16px/1.25 Inter, system-ui, sans-serif;
        font-size: 4.45cqw;
        letter-spacing: -.025em;
        height: 33em;
        overflow: hidden;
    }
    .pocket-dark { background: #101012; color: white; }
    .pocket-status { display: flex; align-items: center; justify-content: space-between; padding: 0 .9em; margin-bottom: 1.6em; }
    .pocket-status::before { content: '9:41'; font-weight: 700; font-size: .85em; }
    .pocket-status::after { content: ''; width: 1.2em; height: .58em; background: currentColor; border-radius: .16em; }
    .pocket-status i { width: 5.8em; height: 1.55em; background: black; border-radius: 2em; }
    .pocket-phone small { font-size: .8em; font-weight: 700; }
    .pocket-phone strong { display: block; font-size: 1.94em; line-height: 1.08; letter-spacing: -.045em; margin: .28em 0; }
    .pocket-ring {
        width: 9.6em;
        height: 9.6em;
        border-radius: 50%;
        margin: 1em auto;
        display: grid;
        place-content: center;
        text-align: center;
        background: radial-gradient(closest-side, #101012 88%, transparent 90%), conic-gradient(#ff890a 75%, #39393b 0);
    }
    .pocket-ring b { font-size: 2.6em; line-height: 1; }
    .pocket-week { display: flex; justify-content: space-between; margin: 1.6em 0 2em; font-size: .68em; }
    .pocket-week span { text-align: center; }
    .pocket-week span::after { content: ''; display: block; width: 1.6em; height: 1.6em; margin: .45em auto 0; border-radius: 50%; border: 1px solid #aaa; }
    .pocket-week span:nth-child(-n+5)::after { content: '✓'; background: #ff890a; color: black; border-color: transparent; line-height: 1.55; }
    .pocket-workout { margin-top: .7em; background: #232326; border: 1px solid #424245; border-radius: .9em; padding: 1em; }
    .pocket-counts { display: flex; margin: 1.45em 0 2em; }
    .pocket-counts div { flex: 1; }
    .pocket-counts div + div { border-left: 1px solid #ddd; padding-left: 1.4em; }
    .pocket-counts b { display: block; font-size: 2.35em; }
    .pocket-session { display: grid; grid-template-columns: 5em 2.6em 1fr auto; align-items: center; gap: .6em; padding: 1.2em 0; border-bottom: 1px solid #ddd; font-size: .84em; }
    .pocket-session i { background: #f0f0f2; padding: .7em 0; border-radius: 50%; text-align: center; font-style: normal; }
    .pocket-session b { display: block; font-size: 1.12em; }
    .pocket-session::after { content: '›'; color: #ef7800; font-size: 1.6em; }
    @media (max-width: 700px) {
        .pocket-pair { grid-template-columns: 100%; max-width: 390px; gap: 44px; }
        .pocket-pair figure:first-child { overflow: hidden; padding: 0 4px; }
    }
    .pocket-pair figcaption span {
        display: block;
        font-size: 16px;
        font-weight: 500;
        margin-top: 4px;
        color: #606064;
    }
    @media (prefers-reduced-motion: no-preference) {
        @keyframes hub-intro { from { opacity: .65; translate: 0 14px; } }
        .hub-hero h1 { animation: hub-intro .55s ease-out; }
        .hub-faq details::details-content {
            interpolate-size: allow-keywords;
            overflow: clip;
            height: 0;
            transition: height .28s ease, content-visibility .28s allow-discrete;
        }
        .hub-faq details[open]::details-content { height: auto; }
        .hub-faq details[open] p { animation: none; }

        @media (min-width: 701px) and (min-height: 690px) {
            #mobile-showcase[data-focus]::after { content: ''; display: block; height: 85vh; }
            #mobile-showcase[data-focus] .pocket-pair {
                position: sticky;
                top: 84px;
                max-width: min(940px, 97vh);
            }
            #mobile-showcase[data-focus] figure {
                transition: scale .45s ease, opacity .45s ease;
                transform-origin: center top;
            }
            #mobile-showcase[data-focus="member"] figure:last-child,
            #mobile-showcase[data-focus="trainer"] figure:first-child {
                scale: .94;
                opacity: .68;
            }
        }
        @supports (animation-timeline: view()) {
            @keyframes hub-zoom { from { scale: .96; } to { scale: 1; } }
            @keyframes hub-depth { from { translate: 0 1.5%; } to { translate: 0 -1.5%; } }
            @keyframes hub-close { from { scale: 1.07; } to { scale: 1; } }
            .hub-hero .hub-screen { animation: hub-zoom linear both; animation-timeline: view(); animation-range: entry 0% cover 55%; }
            .hub-connect .connect-devices img { animation: hub-depth linear both; animation-timeline: view(); }
            .hub-invite > img { animation: hub-close linear both; animation-timeline: view(); animation-range: entry 0% cover 65%; }
            @keyframes pocket-rise { from { transform: translateY(44px); } to { transform: none; } }
            .pocket-pair figure { animation: pocket-rise linear both; animation-timeline: view(); animation-range: entry 0% entry 40%; }
        }
    }
</style>

<section id="mobile-showcase" aria-labelledby="pocket-title">
    <h2 id="pocket-title">Your gym. In your pocket.</h2>
    <p>Members track their progress. Trainers plan their day.</p>
    <div class="pocket-pair">
        <figure>
            <figcaption>Member<span>Track attendance and workouts</span></figcaption>
            <div class="pocket-phone pocket-dark" role="img" aria-label="Member preview showing 18 visits this month and today's chest and triceps workout">
                <div class="pocket-status"><i></i></div>
                <small>ARMOUR 24-7 GYM</small>
                <strong>Good morning,<br>Aarav.</strong>
                <div class="pocket-ring"><b>18</b>Attendance<br>this month</div>
                <div class="pocket-week">
                    <span>MON</span><span>TUE</span><span>WED</span><span>THU</span><span>FRI</span><span>SAT</span><span>SUN</span>
                </div>
                <b>Today’s workout</b>
                <div class="pocket-workout">Chest &amp; Triceps</div>
            </div>
        </figure>
        <figure>
            <figcaption>Trainer<span>Manage PT sessions and schedules</span></figcaption>
            <div class="pocket-phone" role="img" aria-label="Trainer preview showing today's schedule with six sessions and four members">
                <div class="pocket-status"><i></i></div>
                <small>ARMOUR 24-7 GYM</small>
                <strong>Today</strong>
                Tue, Jan 28
                <div class="pocket-counts">
                    <div><b>6</b>Sessions</div>
                    <div><b>4</b>Members</div>
                </div>
                <b>Schedule</b>
                <div class="pocket-session">9:00 AM<i>PS</i><div><b>Priya Shah</b>Strength Training</div></div>
                <div class="pocket-session">10:00 AM<i>RP</i><div><b>Rohan Patel</b>Hypertrophy</div></div>
                <div class="pocket-session">11:00 AM<i>NS</i><div><b>Neha Singh</b>Mobility</div></div>
            </div>
        </figure>
    </div>
</section>
