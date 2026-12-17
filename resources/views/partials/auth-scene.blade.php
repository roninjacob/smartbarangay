{{-- The sky and the shore of Calayo behind the whole account page: hills, the barangay hall, houses, a boat and the sea.
     It always keeps its own shape (nothing is cut off) and follows day, night and the theme with CSS. Decorative. --}}
<div class="au-sky" aria-hidden="true">
    <svg class="au-land" viewBox="0 0 1440 260" fill="none" focusable="false">
        <path class="cloud" d="M150 46a18 18 0 0 1 18-18 26 26 0 0 1 48-6 20 20 0 0 1 22 24Z" fill="var(--au-cloud)"/>
        <path class="cloud is-late" d="M706 34a15 15 0 0 1 15-15 22 22 0 0 1 41-5 17 17 0 0 1 18 20Z" fill="var(--au-cloud)"/>
        <path d="M0 196 170 92l118 74 150-96 168 106 132-82 170 104 142-88 152 92 110-58 128 60v30H0Z" fill="var(--au-hill-far)"/>
        <path d="M0 206 120 150l150 56ZM360 206 540 118l112 56 70-38 138 70ZM900 206l150-74 96 46 92-58 202 86Z" fill="var(--au-hill)"/>
        <g class="au-palm" stroke="var(--au-palm)" stroke-width="5" stroke-linecap="round"><path d="M318 206c2-22 0-38 6-58"/><path d="M324 148c-12-10-24-8-32 2M324 148c12-10 24-8 32 2M324 148c-4-14-14-20-24-20M324 148c4-14 14-20 24-20"/></g>
        <g fill="var(--au-wall)"><path d="M150 206v-44h100v44Z"/><path d="m136 164 64-38 64 38Z"/><path d="M72 206v-30l26-20 26 20v30ZM276 206v-26l22-17 22 17v26ZM470 206v-28l24-19 24 19v28ZM1010 206v-30l26-20 26 20v30ZM1092 206v-24l21-17 21 17v24Z" opacity=".86"/></g>
        <path d="M191 206v-26h18v26ZM163 174h15v15h-15ZM222 174h15v15h-15ZM91 206v-16h14v16ZM291 206v-14h13v14ZM487 206v-15h14v15ZM1029 206v-16h14v16ZM1107 206v-13h12v13Z" fill="var(--au-window)"/>
        <path d="M200 126V98" stroke="var(--au-wall)" stroke-width="3"/><path class="au-flag" d="M201 98h28l-7 8 7 8h-28Z" fill="var(--ds-accent)"/>
        <path d="M0 204h1440v56H0Z" fill="var(--au-sea)"/>
        <g class="boat"><path d="M756 218h66l-10 14h-46Z" fill="var(--au-wall)"/><path d="M787 216v-42l26 35Z" fill="var(--ds-accent)"/><path d="M783 216v-33l-19 28Z" fill="var(--au-wall)"/></g>
        <path class="waves" d="M-100 236{{ str_repeat('c18-8 32-8 50 0s32 8 50 0', 17) }}" stroke="var(--au-wave)" stroke-width="4" opacity=".75"/>
        <path class="waves is-late" d="M-100 251{{ str_repeat('c18-8 32-8 50 0s32 8 50 0', 17) }}" stroke="var(--au-wave)" stroke-width="3" opacity=".45"/>
    </svg>
</div>
