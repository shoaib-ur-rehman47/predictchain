<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

test('overnight opening hours cover the evening and after midnight', function (): void {
    $branch = makeBranch();

    // The seeded default: noon to 2am, every day.
    foreach (range(0, 6) as $day) {
        $branch->openingHours()->create([
            'day_of_week' => $day,
            'opens_at' => '12:00:00',
            'closes_at' => '02:00:00',
            'is_closed' => false,
        ]);
    }

    $tz = (string) config('predictchain.timezone', 'Asia/Karachi');
    $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse('2026-12-23 '.$time, $tz);

    expect($branch->isOpenNow($at('11:00:00')))->toBeFalse()
        ->and($branch->isOpenNow($at('12:00:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('23:30:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('01:30:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('02:00:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('03:00:00')))->toBeFalse();
});

test('same-day opening hours still open and close on time', function (): void {
    $branch = makeBranch();

    foreach (range(0, 6) as $day) {
        $branch->openingHours()->create([
            'day_of_week' => $day,
            'opens_at' => '09:00:00',
            'closes_at' => '23:00:00',
            'is_closed' => false,
        ]);
    }

    $tz = (string) config('predictchain.timezone', 'Asia/Karachi');
    $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse('2026-12-23 '.$time, $tz);

    expect($branch->isOpenNow($at('08:59:00')))->toBeFalse()
        ->and($branch->isOpenNow($at('09:00:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('23:00:00')))->toBeTrue()
        ->and($branch->isOpenNow($at('23:30:00')))->toBeFalse();
});
