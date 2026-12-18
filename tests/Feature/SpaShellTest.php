<?php

declare(strict_types=1);

it('serves the SPA shell for any non-API path', function (string $path): void {
    $this->withoutVite()
        ->get($path)
        ->assertOk()
        ->assertSee('<div id="app"></div>', escape: false);
})->with(['/', '/login', '/journal/entries/42']);

it('does not serve the SPA shell for unknown API paths', function (): void {
    $this->getJson('/api/v1/does-not-exist')->assertNotFound();
});
