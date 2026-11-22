<?php

return [
    'brokers' => env('KAFKA_BROKERS', 'kafka:9092'),
    'topics' => [
        'orders_reserved' => 'orders.reserved',
        'orders_reserved_dlq' => 'orders.reserved.dlq'
    ],
    'consumer_group' => env('KAFKA_CONSUMER_GROUP', 'order-worker')
];

