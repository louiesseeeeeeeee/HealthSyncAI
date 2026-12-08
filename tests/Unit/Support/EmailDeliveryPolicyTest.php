<?php

use App\Support\EmailDeliveryPolicy;

it('enables mail by default in production when no explicit gate is configured', function () {
    expect(EmailDeliveryPolicy::isEnabled(null, 'production'))->toBeTrue();
});

it('keeps mail disabled by default outside production', function () {
    expect(EmailDeliveryPolicy::isEnabled(null, 'local'))->toBeFalse()
        ->and(EmailDeliveryPolicy::isEnabled(null, 'testing'))->toBeFalse();
});

it('respects explicit delivery enablement and disablement in every environment', function () {
    expect(EmailDeliveryPolicy::isEnabled('false', 'production'))->toBeFalse()
        ->and(EmailDeliveryPolicy::isEnabled('true', 'local'))->toBeTrue()
        ->and(EmailDeliveryPolicy::isEnabled('unrecognized', 'production'))->toBeFalse();
});
