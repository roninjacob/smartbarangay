@props(['layer'])
{{-- The bay of Calayo as two layers, so a boat can ride between them: "back" has the hills, gulls and far waves, "front"
     the near waves that cover its hull. Colours and motion: components.css. Decorative. --}}
@if($layer === 'back')
    <svg {{ $attributes->class(['sea-scene', 'is-back']) }} viewBox="0 0 2400 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
        {{-- The second half mirrors the first, so a very wide screen keeps the same size of hills and waves. --}}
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
