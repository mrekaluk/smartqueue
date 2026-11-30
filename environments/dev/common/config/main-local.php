<?php

return [
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                'class' => \yii\symfonymailer\Mailer::class,
                'viewPath' => '@common/mail',
                // send all mails to a file by default.
                'useFileTransport' => true,
                // You have to set
                //
                // 'useFileTransport' => false,
                //
                // and configure a transport for the mailer to send real emails.
                //
                // SMTP server example:
                //    'transport' => [
                //        'scheme' => 'smtps',
                //        'host' => '',
                //        'username' => '',
                //        'password' => '',
                //        'port' => 465,
                //        'dsn' => 'native://default',
                //    ],
                //
                // DSN example:
                //    'transport' => [
                //        'dsn' => 'smtp://user:pass@smtp.example.com:25',
                //    ],
                //
                // See: https://symfony.com/doc/current/mailer.html#using-built-in-transports
                // Or if you use a 3rd party service, see:
                // https://symfony.com/doc/current/mailer.html#using-a-3rd-party-transport
            ],
        ],
    ],
    'components' => [
        'db' => [
            'class' => \yii\db\Connection::class,
            // dev: MariaDB unix-socket auth as the OS user (no password stored)
            'dsn' => 'mysql:unix_socket=/tmp/mysql.sock;dbname=smartqueue',
            'username' => get_current_user(),
            'password' => '',
            'charset' => 'utf8mb4',
        ],
        'hosxp' => [
            // HOSxP (read-only) ใช้เมื่อ params['his.driver'] = 'hosxp'
            // dev: ฐานจำลอง hosxp_dev สร้างด้วย `php yii his/mock-seed`
            'class' => \yii\db\Connection::class,
            'dsn' => 'mysql:unix_socket=/tmp/mysql.sock;dbname=hosxp_dev',
            'username' => get_current_user(),
            'password' => '',
            'charset' => 'utf8mb4',
            'attributes' => [\PDO::ATTR_TIMEOUT => 3],
            'on afterOpen' => static fn($e) => $e->sender->createCommand('SET SESSION TRANSACTION READ ONLY')->execute(),
        ],
        'mailer' => \yii\mail\MailerInterface::class,
    ],
];
