<?php

// Only the disposable Laravel 10/11 CI checkout uses this list.
// Keep every advisory in composer audit and let new advisories block updates.
$laravel = $argv[1] ?? null;
if (!in_array($laravel, ['10', '11'], true)) {
    throw new InvalidArgumentException('Expected Laravel 10 or 11.');
}

// Verified against laravel/framework 10.50.5 and 11.57.2.
$exceptions = array_fill_keys([
    'PKSA-16fm-tg19-kz9f',
    'PKSA-273f-gxck-7gpy',
    'PKSA-2jm5-zg8t-gmsk',
    'PKSA-3hwq-8887-7jyg',
    'PKSA-3x2y-3rbt-8qtd',
    'PKSA-4wqj-2k6d-zyg3',
    'PKSA-4zx3-v5y3-4kd2',
    'PKSA-5dj2-fd25-jhbd',
    'PKSA-6gnv-zb3x-x4nv',
    'PKSA-72qz-99bg-gc1h',
    'PKSA-7567-ypy7-f3yn',
    'PKSA-7fhc-d1t3-wccc',
    'PKSA-8xww-thk8-8pd2',
    'PKSA-9k58-88tz-n56v',
    'PKSA-c3qv-pyjx-rn63',
    'PKSA-ckqv-7yzv-gvdp',
    'PKSA-d5tc-s1qs-h781',
    'PKSA-gzfy-jkc7-87gz',
    'PKSA-h3t8-9js4-fnmt',
    'PKSA-m5cs-t1y6-qpcs',
    'PKSA-mdq4-51ck-6kdq',
    'PKSA-nbbk-znnv-3y2b',
    'PKSA-nrwf-drgv-dtyn',
    'PKSA-qvhs-ry2j-51w5',
    'PKSA-sgm8-1xcp-bj7c',
    'PKSA-sr9t-nhyt-2gqs',
    'PKSA-t3j2-z489-s8s7',
    'PKSA-ttj4-387d-f4dg',
    'PKSA-wc5q-4dzj-9kcd',
    'PKSA-xdzw-wz88-g4fr',
    'PKSA-xggw-63vc-6cjz',
    'PKSA-yxbx-3c9s-cjt9',
    'PKSA-z7tc-rpn4-1cc2',
    'PKSA-zqv1-wb2k-m778',
    'PKSA-zz6c-99qn-3hnd',
], [
    'on-audit' => false,
    'reason' => "Laravel $laravel compatibility tests only. No patched framework release in this branch.",
]);

// Laravel 10 requires nesbot/carbon ^2.67, last available version 2.73.0.
if ($laravel === '10') {
    $exceptions += array_fill_keys(['PKSA-4m8w-st5d-6d84', 'PKSA-f7y1-63y2-26n7'], [
        'on-audit' => false,
        'reason' => 'Carbon 2 is required for Laravel 10 compatibility tests only.',
    ]);
}

echo json_encode($exceptions, JSON_THROW_ON_ERROR);
