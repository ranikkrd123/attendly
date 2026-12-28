<?php

namespace Tests\Feature;

use Tests\HrmsTestCase;

/** The installable app: what it may store, and how pages and missing files are answered. */
class PwaTest extends HrmsTestCase
{
    public function test_the_manifest_makes_the_app_installable(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['Attendly', 'Attendly', 'standalone'], [$manifest['name'], $manifest['short_name'], $manifest['display']]);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));

        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}", $icon['src']);
        }

        $this->get('/')->assertOk()->assertSee('/manifest.webmanifest')->assertSee('<title>Attendly</title>', false);
    }

    public function test_missing_files_and_unknown_api_addresses_are_not_answered_with_the_app_page(): void
    {
        foreach (['/build/assets/old-file.js', '/icons/none.png', '/api/nothing-here'] as $url) {
            $this->get($url)->assertNotFound();
        }

        foreach (['/', '/dashboard', '/my-leave', '/reset-password', '/buildings', '/apiary'] as $url) {
            $this->get($url)->assertOk()->assertSee('id="root"', false);
        }
    }

    public function test_a_refused_request_is_not_stored_either(): void
    {
        $refused = $this->getJson('/api/auth/user')->assertUnauthorized();

        $this->assertStringContainsString('no-store', $refused->headers->get('Cache-Control'));
    }

    public function test_pages_and_private_replies_are_never_stored(): void
    {
        $user = $this->employee()->user;

        foreach (['/dashboard', '/api/auth/user', '/api/payslips/my', '/api/attendance/my?month=7&year=2026'] as $url) {
            $reply = $this->as($user)->get($url)->assertOk();
            $this->assertStringContainsString('no-store', $reply->headers->get('Cache-Control'), $url);
            $reply->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        }

    }

    /** On hosting that serves the project folder, the root .htaccess decides what is reachable. */
    public function test_the_root_htaccess_serves_the_app_files_before_it_refuses_scripts(): void
    {
        $rules = file_get_contents(base_path('.htaccess'));
        $appFiles = strpos($rules, 'RewriteRule ^(sw\.js|manifest\.webmanifest|offline\.html|icons/.+)$ public/$1 [L]');

        $this->assertNotFalse($appFiles);
        $this->assertLessThan(strpos($rules, 'E=ROOTFILE:1'), $appFiles);
    }
}
