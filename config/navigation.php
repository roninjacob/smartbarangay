<?php

// Menu ng sidebar ng admin at resident.
return [
    'resident' => [
        // Parehong destinations ng bottom bar sa phone (Home, My Requests, QR tickets, Account menu).
        'Overview' => [
            ['label' => 'Home', 'icon' => 'dashboard', 'route' => 'resident.home'],
            ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'resident.notifications.index', 'active' => 'resident.notifications.*'],
            // Ang 'live' items ay kumukuha ng number sa update bawat 30 segundo (notification-live.js).
            ['label' => 'Messages', 'icon' => 'chat', 'route' => 'resident.messages.index', 'live' => 'messages'],
        ],
        'My services' => [
            ['label' => 'New request', 'icon' => 'plus', 'route' => 'resident.reservations.create', 'active' => [
                'resident.reservations.create', 'resident.reservations.service', 'resident.reservations.requirements*',
                'resident.reservations.schedule*', 'resident.reservations.confirm', 'resident.reservations.store',
            ]],
            ['label' => 'My Requests', 'icon' => 'document', 'route' => 'resident.reservations.index', 'active' => [
                'resident.reservations.index', 'resident.reservations.show', 'resident.reservations.document-preview.*',
                'resident.reservations.generated.*',
            ]],
            ['label' => 'QR tickets', 'icon' => 'qr', 'route' => 'resident.qr-tickets.index', 'active' => 'resident.qr-tickets.*'],
        ],
    ],
    'admin' => [
        'Daily work' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.home'],
            ['label' => 'Requests', 'icon' => 'document', 'route' => 'admin.reservations.index', 'active' => 'admin.reservations.*'],
            ['label' => 'Print today', 'icon' => 'print', 'route' => 'admin.print-queue.index', 'active' => 'admin.print-queue.*'],
            ['label' => 'Schedules', 'icon' => 'calendar', 'route' => 'admin.schedules.calendar', 'active' => 'admin.schedules.*'],
            ['label' => 'Residents', 'icon' => 'users', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
            ['label' => 'Messages', 'icon' => 'chat', 'route' => 'admin.messages.index', 'active' => 'admin.messages.*', 'live' => 'messages'],
        ],
        'Settings' => [
            // Bawat service binubuksan ang document builder, kaya Services ang daan papunta rito.
            ['label' => 'Services & documents', 'icon' => 'services', 'route' => 'admin.services.index', 'active' => 'admin.services.*'],
            ['label' => 'Sitios', 'icon' => 'pin', 'route' => 'admin.sitios.index', 'active' => 'admin.sitios.*'],
        ],
        'Insights' => [
            ['label' => 'Reports', 'icon' => 'chart', 'active' => 'admin.reports.*', 'children' => [
                ['label' => 'Reservation Report', 'route' => 'admin.reports.reservations'],
                ['label' => 'Collections', 'route' => 'admin.reports.collections'],
                ['label' => 'Recorded Check-ins', 'route' => 'admin.reports.checkins'],
                ['label' => 'Finalized PDFs', 'route' => 'admin.reports.documents'],
            ]],
            ['label' => 'Activity log', 'icon' => 'history', 'route' => 'admin.activity-log.index', 'active' => 'admin.activity-log.*'],
        ],
        'System' => [
            ['label' => 'QR Verification', 'icon' => 'qr', 'route' => 'admin.qr-verification.index', 'active' => 'admin.qr-verification.*'],
            ['label' => 'IoT Dashboard', 'icon' => 'chip', 'route' => 'admin.iot-dashboard.index', 'active' => 'admin.iot-dashboard.*'],
        ],
    ],
];
