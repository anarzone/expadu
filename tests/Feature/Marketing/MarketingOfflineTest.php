<?php

use App\Models\WaitlistSignup;

beforeEach(fn () => config(['app.marketing_offline' => true]));

test('the public site answers 503 with the offline notice while Expadu is paused', function (string $path) {
    $this->get($path)->assertStatus(503)->assertSee('Expadu’s website is offline for now.')->assertDontSee('waitlistForm', escape: false);
})->with(['/', '/tools', '/tools/netto-brutto-calculator', '/blog', '/sitemap.xml']);

test('the waitlist takes nobody while the site is offline', function () {
    $this->postJson('/waitlist', ['email' => 'newcomer@example.com', 'city' => 'Bonn'])->assertStatus(503);

    expect(WaitlistSignup::query()->count())->toBe(0);
});

test('the imprint, the privacy policy and the app stay up, without a way into the offline pages', function () {
    foreach (['/impressum', '/datenschutz'] as $path) {
        $this->get($path)->assertOk()->assertDontSee('waitlistForm', escape: false)->assertDontSee(route('blog.index'), escape: false);
    }

    $this->get('/up')->assertOk();
    $this->get('/login')->assertOk();
});
