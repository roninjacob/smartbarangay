<?php

return [
    'resident' => [
        'Overview' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'resident.home'],
            ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'resident.notifications.index', 'active' => 'resident.notifications.*'],
        ],
        'My services' => [
            ['label' => 'New Reservation', 'icon' => 'plus', 'route' => 'resident.reservations.create', 'active' => [
                'resident.reservations.create', 'resident.reservations.service', 'resident.reservations.requirements*',
                'resident.reservations.schedule*', 'resident.reservations.confirm', 'resident.reservations.store',
            ]],
            ['label' => 'My Reservations', 'icon' => 'document', 'route' => 'resident.reservations.index', 'active' => [
                'resident.reservations.index', 'resident.reservations.show',
            ]],
            ['label' => 'My QR Tickets', 'icon' => 'qr', 'route' => 'resident.qr-tickets.index', 'active' => 'resident.qr-tickets.*'],
            ['label' => 'Request Status', 'icon' => 'status', 'route' => 'resident.request-status.index', 'active' => 'resident.request-status.*'],
        ],
        'Account preferences' => [
            ['label' => 'Settings', 'icon' => 'account', 'route' => 'resident.settings.edit', 'active' => 'resident.settings.*'],
            ['label' => 'Public Website', 'icon' => 'globe', 'route' => 'home'],
        ],
    ],
    'admin' => [
        'Daily work' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.home'],
            ['label' => 'Requests', 'icon' => 'document', 'route' => 'admin.reservations.index', 'active' => 'admin.reservations.*'],
            ['label' => 'Schedules', 'icon' => 'calendar', 'route' => 'admin.schedules.calendar', 'active' => 'admin.schedules.*'],
            ['label' => 'Residents', 'icon' => 'users', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
        ],
        'Settings' => [
            // The document builder is opened per service, so Services is its entry point.
            ['label' => 'Services & documents', 'icon' => 'services', 'route' => 'admin.services.index', 'active' => 'admin.services.*'],
            ['label' => 'Sitios', 'icon' => 'pin', 'route' => 'admin.sitios.index', 'active' => 'admin.sitios.*'],
            // A section of the Schedules page; Schedules itself carries the current-page state.
            ['label' => 'Office hours', 'icon' => 'clock', 'route' => 'admin.schedules.calendar', 'fragment' => 'office-hours', 'active' => false],
        ],
        'Insights' => [
            ['label' => 'Reports', 'icon' => 'chart', 'active' => 'admin.reports.*', 'children' => [
                ['label' => 'Reservation Report', 'route' => 'admin.reports.reservations'],
                ['label' => 'Collections', 'route' => 'admin.reports.collections'],
                ['label' => 'Recorded Check-ins', 'route' => 'admin.reports.checkins'],
                ['label' => 'Finalized PDFs', 'route' => 'admin.reports.documents'],
            ]],
            ['label' => 'Activity log', 'icon' => 'history', 'route' => 'admin.reservation-logs.index', 'active' => 'admin.reservation-logs.*'],
        ],
        'System' => [
            ['label' => 'QR Verification', 'icon' => 'qr', 'route' => 'admin.qr-verification.index', 'active' => 'admin.qr-verification.*'],
            ['label' => 'IoT Dashboard', 'icon' => 'chip', 'route' => 'admin.iot-dashboard.index', 'active' => 'admin.iot-dashboard.*'],
        ],
        'Preferences' => [
            ['label' => 'Settings', 'icon' => 'account', 'route' => 'admin.settings.edit', 'active' => 'admin.settings.*'],
            ['label' => 'Public Website', 'icon' => 'globe', 'route' => 'home'],
        ],
    ],
];
