<?php

declare(strict_types=1);

return [
    'refusals' => [
        'not_permitted' => 'You are not allowed to moderate plugins.',
        'note_required' => 'Say why in a note before rejecting something for good.',
        'release_mismatch' => 'That release does not belong to this plugin.',
        'not_pending' => 'Only a release that is waiting for review can be approved.',
        'quarantined' => 'A quarantined release stays hidden until its quarantine is lifted. It can only be rejected.',
        'already_reported' => 'You have already reported this plugin.',
        'already_reviewed' => 'This report has already been reviewed.',
    ],

    'notes' => [
        'plugin_approved' => 'Plugin approved.',
        'plugin_rejected' => 'Plugin rejected.',
        'release_approved' => 'Release v:version approved.',
        'release_rejected' => 'Release v:version rejected.',
        'file_replaced' => 'Replaced the file of v:version. Old SHA-256: :old. New SHA-256: :new.',
        'release_superseded' => 'Release v:version replaced by a newer upload.',
        'releases_archived' => 'Archived :count release(s): :versions.',
    ],

    'defaults' => [
        'author' => 'the author',
    ],
];
