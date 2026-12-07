@props(['name' => 'document'])
{{-- Line icons (24px grid, 2px stroke). Paths marked "mockup" are copied from docs/design/direction-d.html. --}}
@php
    $iconPaths = [
    'check' => 'M5 12.5l4.5 4.5L19 7',                                                              // mockup
    'lock' => 'M6 11h12v10H6z M8.5 11V7.5a3.5 3.5 0 0 1 7 0V11',                                     // mockup
    'inbox' => 'M4 4h16v10h-4l-2 3h-4l-2-3H4z M4 14v6h16v-6',                                        // mockup
    'arrow' => 'M5 12h14 M13 6l6 6-6 6',                                                             // mockup
    'bag' => 'M5 8h14l-1.2 12.5H6.2z M9 8V6.5a3 3 0 0 1 6 0V8',                                      // mockup
    'calendar' => 'M4 6h16v14H4z M4 10h16 M8 3v5 M16 3v5',                                           // mockup
    'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z M21 21l-5-5',                                 // mockup
    'exclaim' => 'M12 4v10 M12 18.5h.01',                                                            // mockup
    'dashboard' => 'M3 11 12 4l9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',                      // mockup
    'users' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2 21c0-4 3-6 7-6s7 2 7 6 M16 4a4 4 0 0 1 0 7 M18 15c2.5.5 4 2.5 4 6', // mockup
    'document' => 'M6 3h8l5 5v13H6z M14 3v5h5 M9 13h7 M9 17h5',                                      // mockup
    'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 7v5l3 2',                                  // mockup
    'status' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 7v5l3 2',
    'bell' => 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z M10 21h4',                                           // mockup
    'qr' => 'M4 4h6v6H4z M14 4h6v6h-6z M4 14h6v6H4z M14 14h2v2h-2z M18 18h2v2h-2z M14 19h2 M19 14h1', // mockup
    'chart' => 'M4 20V11 M10 20V4 M16 20v-8 M2 20h20',                                               // mockup
    'minus-circle' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M7 12h10',                              // mockup
    'services' => 'M12 3 2 8l10 5 10-5z M2 13l10 5 10-5',                                            // mockup
    'pin' => 'M12 21s-7-6.5-7-12a7 7 0 0 1 14 0c0 5.5-7 12-7 12z M12 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4z', // mockup
    'list' => 'M8 6h13 M8 12h13 M8 18h13 M3.5 6h.01 M3.5 12h.01 M3.5 18h.01',                         // mockup
    'close' => 'M6 6l12 12 M18 6 6 18',                                                              // mockup
    'cash' => 'M3 7h18v10H3z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M6 10v4 M18 10v4',                   // mockup
    'refresh' => 'M4 12a8 8 0 1 0 2.4-5.7 M4 4v5h5',                                                 // mockup
    'moon' => 'M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z',                                   // mockup
    'download' => 'M12 3v12 M7 10l5 5 5-5 M4 21h16',                                                 // mockup
    'plus' => 'M12 5v14 M5 12h14',                                                                   // mockup
    'minus' => 'M5 12h14',
    'alert' => 'M12 3.5 2.5 20h19z M12 10v4.5 M12 17.2h.01',                                         // mockup
    'check-circle' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M8 12.2l2.8 2.8L16 9.5',               // mockup
    'ban' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M5.8 18.2 18.2 5.8',                             // mockup
    'x-circle' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M9 9l6 6 M15 9l-6 6',
    'support' => 'M4 13v-2a8 8 0 0 1 16 0v2 M4 12H3v6h4v-6H4z M20 12h1v6h-4v-6h3z M20 18c0 3-3 3-6 3',
    'account' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M4 21v-1a8 8 0 0 1 16 0v1',
    'history' => 'M3 11a9 9 0 1 1 2 7 M3 5v6h6 M12 7v5l3 2',
    'logout' => 'M9 4H4v16h5 M9 12h12 M17 8l4 4-4 4',
    'menu' => 'M4 6h16 M4 12h16 M4 18h16',
    'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M3 12h18 M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3z',
    'chip' => 'M7 7h10v10H7z M10 10h4v4h-4z M9 3v4 M15 3v4 M9 17v4 M15 17v4 M3 9h4 M3 15h4 M17 9h4 M17 15h4',
    'chevron' => 'M9 6l6 6-6 6',
    'chevron-left' => 'M15 6l-6 6 6 6',
    'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 11v6 M12 7.5h.01',
    'sidebar' => 'M3 4h18v16H3z M9 4v16',
    'print' => 'M7 9V3h10v6 M7 18H4v-8h16v8h-3 M7 14h10v7H7z',
    'trash' => 'M4 7h16 M9 7V4h6v3 M6 7l1 14h10l1-14',
    ];
@endphp
<svg {{ $attributes->class(['app-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $iconPaths[$name] ?? $iconPaths['document'] }}"/></svg>
