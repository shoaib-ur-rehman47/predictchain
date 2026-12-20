<?php

declare(strict_types=1);

/*
| app/Support/helpers.php is loaded through composer.json autoload.files
| — no manual require anywhere. These tests prove money() and
| money_minor() resolve in the running app.
*/

test('money() formats integer minor units as rupees', function (): void {
    expect(money(125000))->toBe('Rs 1,250.00')
        ->and(money(85000))->toBe('Rs 850.00')
        ->and(money(0))->toBe('Rs 0.00');
});

test('money_minor() converts rupees to integer minor units', function (): void {
    expect(money_minor(1250.00))->toBe(125000)
        ->and(money_minor(850.5))->toBe(85050);
});
