<?php

use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

it('renders a file input wired to the profile\'s endpoint, with the script once', function (): void {
    $view = $this->blade('<x-tus::upload profile="documents" name="files" multiple accept="text/plain" id="files" /><x-tus::upload profile="public" name="cover" />');

    $view->assertSee('data-endpoint="http://localhost/tus/documents"', false)
        ->assertSee('data-name="files"', false)
        ->assertSee('data-multiple', false)
        ->assertSee('data-label-remove="Remove"', false)
        ->assertSee('id="files"', false)
        ->assertSee('accept="text/plain"', false)
        ->assertSee('data-endpoint="http://localhost/tus/public"', false);

    expect(substr_count((string) $view, 'vendor/tus/tus.js'))->toBe(1);
});
