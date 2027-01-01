<?php

use App\Livewire\Admin\CallCentre\Campaigns;
use App\Livewire\Admin\CallCentre\Channel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;

uses(LazilyRefreshDatabase::class);
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

test('every page of a section opens with one current menu item and only its own channels', function (string $section, string $other): void {
    $this->actingAs(staffManager());
    ['label' => $label, 'route' => $route] = Channel::SECTIONS[$section];
    $pages = [
        [route($route.'overview'), 'Overview'],
        [route($route.'campaigns.index'), 'Campaign Management'],
        [route($route.'campaigns.create'), 'Create campaign'],
        [route($route.'reports'), 'Reports & Analytics'],
    ];
    foreach (Channel::forSection($section) as $key => $channel) {
        $pages[] = [route($route.'channel', $key), $channel['label']];
    }
    if ($section === 'calls') {
        $pages[] = [route('admin.call-centre.logs'), 'Call Logs'];
    }

    foreach ($pages as [$url, $text]) {
        $response = $this->get($url)->assertOk()->assertSee($text)->assertSee(rtrim($label, 's').' workspace')->assertSee('Prototype with sample data.');
        expect(substr_count($response->getContent(), 'aria-current="page"'))->toBe(1);
        $main = str($response->getContent())->after('id="main-content"')->toString();
        foreach (Channel::forSection($other) as $key => $channel) {
            expect($main)->not->toContain('name="cc-channel" value="'.$key.'"')->not->toContain('<option value="'.$key.'">')->not->toContain(e($channel['description']));
        }
    }
})->with([['calls', 'messages'], ['messages', 'calls']]);

test('the supporting modules hold the only call centre and communications menus', function (): void {
    $this->actingAs(staffManager());

    foreach (['admin.calls.index' => 'Customer Calls', 'admin.communications.index' => 'Templates & Letters'] as $route => $label) {
        $response = $this->get(route($route))->assertOk()
            ->assertSeeInOrder(['Supporting modules', 'id="nav-group-call-centre"', 'id="nav-group-communications"'], false)
            ->assertSee('href="'.route($route).'" class="sidebar-link" aria-label="'.e($label).'"  aria-current="page"', false);
        $html = $response->getContent();
        expect(substr_count($html, 'id="nav-group-call-centre"'))->toBe(1)
            ->and(substr_count($html, 'id="nav-group-communications"'))->toBe(1)
            ->and(substr_count($html, 'aria-current="page"'))->toBe(1);
    }
});

test('a channel opens only in its own section', function (): void {
    $this->actingAs(staffManager());

    foreach (['/admin/call-centre/email', '/admin/call-centre/fax', '/admin/communications/smart-dialer', '/admin/communications/fax'] as $url) {
        $this->get($url)->assertNotFound();
    }
});

test('each section needs the same permissions as its live workspace', function (): void {
    $this->get(route('admin.call-centre.overview'))->assertRedirect(route('login'));
    $this->get(route('admin.messaging.overview'))->assertRedirect(route('login'));

    $actor = staffManager();
    $actor->syncRoles([]);
    $actor->givePermissionTo(['admin.access', 'customers.view', 'calls.record']);
    $this->actingAs($actor)->get(route('admin.call-centre.overview'))->assertOk()->assertDontSee('nav-group-communications', false);
    $this->get(route('admin.messaging.overview'))->assertForbidden();

    $actor->syncPermissions(['admin.access', 'communications.view', 'communications.compose']);
    $this->get(route('admin.messaging.overview'))->assertOk()->assertDontSee('nav-group-call-centre', false);
    $this->get(route('admin.call-centre.overview'))->assertForbidden();
});

test('the section cannot be changed from the browser', function (): void {
    $this->actingAs(staffManager());

    Livewire::test(Campaigns::class)->set('section', 'messages');
})->throws(Exception::class, 'Cannot update locked property');
