<x-guest-layout title="Gym management software features | GymDeskHub" meta-description="Manage members, attendance, payments, WhatsApp reminders, trainers, biometric access and reports with GymDeskHub.">
@include('public.partials.feature-intro-style')
<section class="product-intro">
    <h1>One gym.<br><span>One connected workspace.</span></h1>
    <p>Manage enquiries, memberships, payments and coaching in one place.</p>
    <div><a href="{{ route('contact') }}">Book a Demo ↗</a><a href="{{ route('pricing') }}">View pricing ›</a></div>
</section>
<nav class="gd-feature-nav product-links" aria-label="Feature navigation">
    <div>
        <a href="#members" class="active" aria-current="location">Membership &amp; CRM</a>
        <a href="#attendance">Attendance &amp; access</a>
        <a href="#payments">Billing &amp; finance</a>
        <a href="#member-app">Member App</a>
        <a href="#trainers">Trainers &amp; PT</a>
        <a href="#nutrition">Workout &amp; nutrition</a>
        <a href="#pos">POS &amp; Fuel Bar</a>
        <a href="#whatsapp">WhatsApp</a>
        <a href="#reports">Reports</a>
    </div>
</nav>
<section id="members" class="product-crm" aria-labelledby="crm-heading">
    <div class="crm-panel">
        <div>
            <span>01 / Membership &amp; CRM</span>
            <h2 id="crm-heading">From enquiry<br>to renewal.</h2>
            <p>See where leads come from, schedule follow-ups and keep each member’s history together.</p>
            <details>
                <summary>Explore memberships</summary>
                <p>Register individuals, couples or groups. Keep a separate profile for each member and track renewals and health declarations.</p>
            </details>
        </div>
        <div class="crm-sample" role="group" aria-label="Illustrative enquiry with sample data">
            <div class="crm-line"><strong>Enquiries</strong><span aria-hidden="true">+ Add enquiry</span></div>
            <div class="crm-line"><b aria-hidden="true">PM</b><div><strong>Priya Mehta</strong><br>Instagram</div><span>Converted</span></div>
            <ol>
                <li>Enquiry received <span>02 Dec</span></li>
                <li>Follow-up <span>05 Dec</span></li>
                <li>Annual membership started <span>12 Dec</span></li>
            </ol>
            <div class="crm-total">Time to join <b>10 days</b></div>
        </div>
    </div>
</section>
<section id="attendance" class="product-access" aria-labelledby="access-title">
    <div id="biometric" class="access-layout">
        <div class="access-reader">
            <img src="{{ asset('images/marketing/attendance-reader.webp') }}" width="1672" height="941"
                 loading="lazy" decoding="async" alt="Illustration of a biometric terminal confirming a check-in">
        </div>
        <div class="access-copy">
            <span>02 / Attendance &amp; access</span>
            <h2 id="access-title">See who’s in.<br><span>As they arrive.</span></h2>
            <p>Connect a compatible biometric device and review daily check-ins from your front desk.</p>
            <dl aria-label="Sample check-in">
                <div><dt>Latest check-in</dt><dd>08:42 AM</dd></div>
                <div><dt>Membership</dt><dd>Active</dd></div>
            </dl>
            <a href="{{ route('contact') }}">Check device compatibility ↗</a>
        </div>
    </div>
</section>
<section id="payments" aria-labelledby="billing-title">
    <div class="billing-layout">
        <div class="billing-copy">
            <span>03 / Billing &amp; finance</span>
            <h2 id="billing-title">Every payment.<br><span>Every balance.</span></h2>
            <p>Record partial payments, track outstanding dues and issue receipts from the front desk.</p>
            <a href="#reports">Explore reports ↗</a>
        </div>
        <div class="billing-stage" x-data="{ paid: false, receipt: false }">
            <div class="billing-card">
                <div class="billing-heading">
                    <h3>Payment summary</h3>
                    <span x-text="paid ? 'Paid in full' : 'Partially paid'">Partially paid</span>
                </div>
                <strong>Annual group membership</strong>
                <div>3 members · Interactive demo</div>
                <dl aria-live="polite">
                    <div><dt>Package total</dt><dd>₹25,000</dd></div>
                    <div><dt>Paid via UPI</dt><dd x-text="paid ? '₹25,000' : '₹15,000'">₹15,000</dd></div>
                    <div><dt>Balance due</dt><dd x-text="paid ? '₹0' : '₹10,000'">₹10,000</dd></div>
                </dl>
                <progress max="25000" value="15000" :value="paid ? 25000 : 15000" aria-label="Demo collections"></progress>
                <span x-text="paid ? '100% collected' : '60% collected'">60% collected</span>
                <div class="billing-buttons">
                    <button type="button" @click="paid = !paid; receipt = false"
                            x-text="paid ? 'Reset demo' : 'Record payment'">Record payment</button>
                    <button type="button" @click="receipt = !receipt" :aria-expanded="receipt"
                            aria-controls="demo-receipt" x-text="receipt ? 'Hide receipt' : 'View receipt'">View receipt</button>
                </div>
                <div id="demo-receipt" x-show="receipt" style="display:none">
                    <strong>Sample receipt · UPI</strong>
                    <div>Annual group membership</div>
                    <div x-text="paid ? 'Final payment received: ₹10,000' : 'Payment received: ₹15,000'"></div>
                    <small>For illustration only. No money was transferred.</small>
                </div>
            </div>
        </div>
    </div>
</section>
<section id="member-app" aria-labelledby="member-app-title">
    <span>04 / Member app</span>
    <h2 id="member-app-title">Your gym, in their pocket.</h2>
    <p>Members can check their plan, follow workouts and track progress.</p>
    <div class="member-screens" role="region" tabindex="0" aria-label="Member app previews. Swipe or use arrow keys to browse.">
        {{-- Each viewport frames one phone below the original artwork's heading. --}}
        @foreach ([
            [98, 'Membership status, plan expiry and monthly attendance calendar'],
            [547, 'Today’s upper body workout with exercises, sets and reps'],
            [1000, 'Progress chart and body measurements for weight, chest and waist'],
        ] as [$left, $description])
            <svg viewBox="{{ $left }} 210 436 804" role="img" aria-label="{{ $description }}" overflow="hidden">
                <image href="{{ asset('images/marketing/member-tour.webp') }}" width="1536" height="1024"/>
            </svg>
        @endforeach
    </div>
</section>
<section id="trainers" aria-labelledby="coach-title">
    <div class="coach-layout">
        <div class="coach-copy">
            <span>05 / Trainers &amp; personal training</span>
            <h2 id="coach-title">Every session.<br><span>Accounted for.</span></h2>
            <p>Give trainers a daily schedule, track remaining sessions and confirm each visit with a member OTP.</p>
            <details>
                <summary>Explore coaching</summary>
                <p>Assign members to trainers, share workout and diet plans, and track how many personal training sessions each member has left.</p>
            </details>
        </div>
        <div class="coach-stage">
            <div class="coach-schedule" role="group" aria-label="Sample trainer schedule">
                <h3>Today’s sessions</h3>
                <time datetime="2027-01-04">Mon, 4 Jan</time>
                <div class="coach-week" aria-hidden="true">
                    @foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)
                        <span>{{ $day }}<b>{{ $loop->index + 4 }}</b></span>
                    @endforeach
                </div>
                @foreach ([
                    ['08:00 AM', 'Rohan Shah', 'Completed', 403],
                    ['09:00 AM', 'Neha Patel', 'Scheduled', 529],
                    ['10:30 AM', 'Aarav Desai', 'Scheduled', 731],
                ] as [$slot, $person, $status, $top])
                    <div class="coach-slot">
                        <div class="coach-row">
                            <svg viewBox="813 {{ $top }} 86 86" aria-hidden="true" overflow="hidden">
                                <image href="{{ asset('images/marketing/coach-day.webp') }}" width="1672" height="941"/>
                            </svg>
                            <div><b>{{ $slot }}</b>{{ $person }}</div>
                            <span>{{ $status }}</span>
                        </div>
                        @if ($loop->index === 1)
                            <details>
                                <summary>8 of 12 sessions remaining <span>Verify OTP</span></summary>
                                <p>In this example, the assigned trainer verifies the member’s code before completing the session. No real OTP is needed here.</p>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
<section class="tour-block tour-dark" id="nutrition" aria-labelledby="nutrition-title">
    <div class="tour-inner">
        <div>
            <span>06 / Workout &amp; nutrition</span>
            <h2 id="nutrition-title">Plan the workout.<br><span>Plan the meals.</span></h2>
            <p>Give members a daily workout and meal plan they can follow from their phone.</p>
            <div class="tour-line"><small>01</small> Exercise sets and reps</div>
            <div class="tour-line"><small>02</small> Meal-by-meal guidance</div>
        </div>
        <img src="{{ asset('images/marketing/plans.webp') }}" width="842" height="844" loading="lazy" decoding="async"
             alt="Sample member screens with an upper-body workout and a daily menu including a paneer rice bowl.">
    </div>
</section>
<section class="tour-block" id="pos" aria-labelledby="pos-title">
    <div class="tour-inner">
        <div>
            <span>07 / POS &amp; Fuel Bar</span>
            <h2 id="pos-title">From checkout<br><span>to pickup.</span></h2>
            <p>Record counter sales and see which Fuel Bar orders to prepare for tomorrow.</p>
        </div>
        <div class="tour-card">
            <small>Fuel Bar · Sample order #104</small>
            <strong>Tomorrow, 8:30 am</strong>
            <div class="tour-line">Paneer rice bowl <b>₹180</b></div>
            <div class="tour-line">Banana shake <b>₹120</b></div>
            <div class="tour-line">Paid via UPI <b>₹300</b></div>
        </div>
    </div>
</section>
<section class="tour-block tour-mist" id="whatsapp" aria-labelledby="whatsapp-title">
    <div class="tour-inner">
        <div>
            <span>08 / WhatsApp</span>
            <h2 id="whatsapp-title">Renewals.<br><span>Right on time.</span></h2>
            <p>Find expiring memberships and prepare a personal WhatsApp reminder for each member.</p>
        </div>
        <div class="tour-card">
            <small>Renewal reminder · Sample draft</small>
            <strong>Aarav Mehta</strong>
            <blockquote>Hi Aarav, your annual membership ends on 12 January. Would you like to renew for another year?</blockquote>
        </div>
    </div>
</section>
<section class="tour-block" id="reports" aria-labelledby="reports-title">
    <div class="tour-inner">
        <div>
            <span>09 / Reports</span>
            <h2 id="reports-title">See what’s paid.<br><span>And what’s due.</span></h2>
            <p>Compare collections with outstanding dues, then check renewals and attendance for the same period.</p>
        </div>
        <div class="tour-card">
            <small>December · Sample membership billing</small>
            <strong>₹4,00,000 billed</strong>
            <div class="tour-meter" aria-hidden="true"></div>
            <div class="tour-line">Collected · 85% <b>₹3,40,000</b></div>
            <div class="tour-line">Outstanding · 15% <b>₹60,000</b></div>
        </div>
    </div>
</section>
<section class="tour-block tour-dark tour-close">
    <h2>See GymDesk Hub in action.</h2>
    <div>
        <a href="{{ route('contact') }}">Book a demo ↗</a>
        <a href="{{ route('register') }}">Start free ›</a>
    </div>
</section>
</x-guest-layout>
