<?php

return [
    'components' => [
        'db' => [
            'dsn' => 'mysql:unix_socket=/tmp/mysql.sock;dbname=smartqueue_test',
        ],
        'hosxp' => [
            'dsn' => 'mysql:unix_socket=/tmp/mysql.sock;dbname=hosxp_test',
        ],
    ],
];
