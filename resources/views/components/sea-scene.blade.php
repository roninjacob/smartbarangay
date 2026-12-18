@props(['layer'])
{{--
    Dagat ng Calayo sa dalawang layer para makadaan ang bangka sa gitna: nasa "back" ang bundok, ibon at
    malayong alon, nasa "front" ang malapit na alon na tumatakip sa bangka. Kulay at galaw: components.css.
    Pang-design lang.
--}}
@if($layer === 'back')
    <svg {{ $attributes->class(['sea-scene', 'is-back']) }} viewBox="0 0 2400 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
        {{--
            Kinopya ang unang kalahati sa pangalawa, para pareho ang laki ng bundok at alon sa malapad na
            screen.
        --}}
        <path class="far-hills" d="M0 96 130 40l95 34 120-58 140 62 110-34 130 50 120-62 135 50 100-30 120 48v94H0Z"/><path class="far-hills" transform="matrix(-1 0 0 1 2400 0)" d="M0 96 130 40l95 34 120-58 140 62 110-34 130 50 120-62 135 50 100-30 120 48v94H0Z"/>
        <path class="near-hills" d="M0 104 90 76l130 24 150-38 160 42 170-26 140 24 130-34 120 30 110-14v106H0Z"/><path class="near-hills" transform="matrix(-1 0 0 1 2400 0)" d="M0 104 90 76l130 24 150-38 160 42 170-26 140 24 130-34 120 30 110-14v106H0Z"/>
        <path class="sky-day gulls" transform="translate(600 0)" d="M770 26q7-8 13 0 6-8 13 0M812 44q5-6 10 0 5-6 10 0M690 48q5-6 10 0 5-6 10 0"/>
        <path class="waves is-far" d="M-200 84q25-13 50 0{{ str_repeat('t50 0', 56) }}V190H-200Z"/>
    </svg>
@else
    <svg {{ $attributes->class(['sea-scene', 'is-front']) }} viewBox="0 0 2400 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
        <path class="waves" d="M-200 92q25-14 50 0{{ str_repeat('t50 0', 56) }}V190H-200Z"/>
        <path class="waves is-foam" d="M-200 92q25-14 50 0{{ str_repeat('t50 0', 56) }}"/>
    </svg>
@endif
