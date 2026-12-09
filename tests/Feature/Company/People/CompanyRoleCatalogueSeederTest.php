<?php

use App\Support\Company\CompanyRoleCatalogue;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('gives every catalogue role its permissions on the first run with model events muted', function () {
    /* `DatabaseSeeder` runs this way, so the permission cache is never dropped for us. */
    Model::withoutEvents(fn () => (new CompanyRoleCatalogueSeeder)->run());

    foreach (CompanyRoleCatalogue::roles() as $name => $role) {
        expect(Role::findByName($name, 'web')->permissions()->pluck('name')->all())
            ->toEqualCanonicalizing($role['permissions']);
    }
});
