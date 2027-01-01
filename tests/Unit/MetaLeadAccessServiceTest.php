<?php

use Tests\Support\AccessTestHelpers;
use Webkul\MetaLead\Services\MetaLeadAccessService;

it('allows admins to view any meta lead without checking assignments', function () {
    $admin = AccessTestHelpers::user(['admin' => true, 'id' => 1]);

    $admin->status = 1;
    $admin->setRelation('roles', collect([$admin->role]));
    $this->actingAs($admin, 'user');

    expect(app(MetaLeadAccessService::class)->isAdmin())->toBeTrue();
});

it('identifies non-admin users correctly', function () {
    $user = AccessTestHelpers::user(['id' => 5]);

    $user->status = 1;
    $user->setRelation('roles', collect([$user->role]));
    $this->actingAs($user, 'user');

    expect(app(MetaLeadAccessService::class)->isAdmin())->toBeFalse();
});

it('denies meta lead access for guests', function () {
    auth()->guard('user')->logout();

    $metaLead = new \Webkul\MetaLead\Models\MetaLead;

    expect(app(MetaLeadAccessService::class)->canView($metaLead))->toBeFalse();
});

it('enforces role-specific Meta actions without requiring assignment', function () {
    $user = AccessTestHelpers::user();
    $user->status = 1;
    $user->role->permissions = ['meta_leads', 'meta_leads.view'];
    $user->setRelation('roles', collect([$user->role]));
    $this->actingAs($user, 'user');
    $service = app(MetaLeadAccessService::class);
    expect($service->can('index'))->toBeTrue()
        ->and($service->canView(new \Webkul\MetaLead\Models\MetaLead))->toBeTrue()
        ->and($service->can('edit'))->toBeFalse()
        ->and($service->can('delete'))->toBeFalse();
    $user->status = 0;
    expect($service->can('view'))->toBeFalse();
});
