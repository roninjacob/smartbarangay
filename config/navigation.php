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
        'Overview' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.home'],
            ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'admin.notifications.index', 'active' => 'admin.notifications.*'],
        ],
        'Barangay operations' => [
            ['label' => 'Reservations', 'icon' => 'document', 'route' => 'admin.reservations.index', 'active' => 'admin.reservations.*'],
            ['label' => 'Schedules', 'icon' => 'calendar', 'route' => 'admin.schedules.calendar', 'active' => 'admin.schedules.*'],
            ['label' => 'QR Verification', 'icon' => 'qr', 'route' => 'admin.qr-verification.index', 'active' => 'admin.qr-verification.*'],
            ['label' => 'IoT Dashboard', 'icon' => 'chip', 'route' => 'admin.iot-dashboard.index', 'active' => 'admin.iot-dashboard.*'],
            ['label' => 'Services & Documents', 'icon' => 'services', 'route' => 'admin.services.index', 'active' => 'admin.services.*'],
            ['label' => 'Residents & Users', 'icon' => 'users', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
            ['label' => 'Sitios', 'icon' => 'globe', 'route' => 'admin.sitios.index', 'active' => 'admin.sitios.*'],
            ['label' => 'Activity Logs', 'icon' => 'history', 'route' => 'admin.reservation-logs.index', 'active' => 'admin.reservation-logs.*'],
        ],
        'Reports' => [
            ['label' => 'Reservation Report', 'icon' => 'chart', 'route' => 'admin.reports.reservations', 'active' => 'admin.reports.reservations'],
            ['label' => 'Collections', 'icon' => 'cash', 'route' => 'admin.reports.collections', 'active' => 'admin.reports.collections'],
            ['label' => 'Recorded Check-ins', 'icon' => 'history', 'route' => 'admin.reports.checkins', 'active' => 'admin.reports.checkins'],
            ['label' => 'Finalized PDFs', 'icon' => 'document', 'route' => 'admin.reports.documents', 'active' => 'admin.reports.documents'],
        ],
        'Administration' => [
            ['label' => 'Settings', 'icon' => 'account', 'route' => 'admin.settings.edit', 'active' => 'admin.settings.*'],
            ['label' => 'Public Website', 'icon' => 'globe', 'route' => 'home'],
        ],
    ],
];
