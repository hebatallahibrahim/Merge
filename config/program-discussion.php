<?php

// Ported from the CRS.


return [
    'per_page' => 20,
    'max_body_length' => 5000,
    'max_attachments' => 5,
    'max_attachment_kilobytes' => 10240,
    'ffmpeg_binary' => env('PROGRAM_DISCUSSION_FFMPEG_BINARY'),
    'allowed_mimes' => [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'video/mp4',
        'video/webm',
        'text/plain',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ],
    'allowed_extensions' => [
        'pdf',
        'jpg',
        'jpeg',
        'jfif',
        'png',
        'gif',
        'webp',
        'mp4',
        'webm',
        'txt',
        'csv',
        'doc',
        'docx',
        'xls',
        'xlsx',
    ],
];
