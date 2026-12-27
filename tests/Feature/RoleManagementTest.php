<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use LogicException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->superusuario()->create();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    public function test_every_permission_belongs_to_exactly_one_group(): void
    {
        $this->assertEqualsCanonicalizing(
            array_keys(Access::PERMISSIONS),
            Arr::flatten(array_column(Access::GROUPS, 'permisos')),
        );
        $this->assertSame(array_keys(Access::ROLES), array_keys(Access::ROLE_INFO));
    }

    public function test_only_users_with_permission_can_manage_roles(): void
    {
        $this->get(RoleResource::getUrl('index'))->assertOk()->assertSee('Jefe comercial');

        $jefe = User::factory()->empresa()->create()->assignRole('jefe_comercial');
        $this->actingAs($jefe)->get(RoleResource::getUrl('index'))->assertForbidden();

        $gerente = User::factory()->empresa()->create()->assignRole('gerente');
        $this->actingAs($gerente)->get(RoleResource::getUrl('create'))->assertOk();
    }

    public function test_creating_a_role_saves_its_permissions_and_adds_view(): void
    {
        Livewire::test(CreateRole::class)
            ->fillForm([
                'etiqueta' => 'Contabilidad General',
                'permisos.clientes' => ['clientes.gestionar'],
                'permisos.ordenes' => ['oc.ver'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(RoleResource::getUrl('index'));

        $role = Role::findByName('contabilidad_general');
        $this->assertSame('Contabilidad General', $role->etiqueta);
        $this->assertPermissions(['clientes.gestionar', 'clientes.ver', 'oc.ver'], $role);
    }

    public function test_list_shows_who_created_each_role(): void
    {
        Livewire::test(CreateRole::class)
            ->fillForm(['etiqueta' => 'Contabilidad'])
            ->call('create')
            ->assertHasNoFormErrors();
        $sinRegistro = Role::create(['name' => 'bodega']);
        $sinRegistro->update(['creado_por' => null]);

        Livewire::test(ListRoles::class)
            ->set('tableRecordsPerPage', 25)
            ->assertTableColumnStateSet('creado_por', $this->admin->name, Role::findByName('contabilidad'))
            ->assertTableColumnStateSet('creado_por', 'Default', Role::findByName('gerente'))
            ->assertTableColumnStateSet('creado_por', 'Sin registro', $sinRegistro);
    }

    public function test_all_permissions_can_be_selected_and_cleared_at_once(): void
    {
        User::factory()->empresa()->create()->assignRole('it');
        $cliente = Role::findByName('cliente');

        $page = Livewire::test(EditRole::class, ['record' => $cliente->getRouteKey()])
            ->callAction(TestAction::make('seleccionarTodosLosPermisos')->schemaComponent())
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertPermissions(array_keys(Access::PERMISSIONS), $cliente);

        // Tener todos los permisos no abre el rol IT.
        $user = User::factory()->empresa()->create()->assignRole('cliente');
        $this->assertFalse($user->can('update', Role::findByName('it')));

        $page->callAction(TestAction::make('quitarTodosLosPermisos')->schemaComponent())
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertPermissions([], $cliente);
    }

    public function test_form_buttons_stay_visible_on_every_create_and_edit_screen(): void
    {
        $urls = [
            RoleResource::getUrl('create'),
            RoleResource::getUrl('edit', ['record' => Role::findByName('asesor')]),
            UserResource::getUrl('create'),
            UserResource::getUrl('edit', ['record' => $this->admin]),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertSee('<form id="form"', false)->assertSee('form#form > :last-child', false);
        }
    }

    public function test_role_names_cannot_be_repeated(): void
    {
        Livewire::test(CreateRole::class)
            ->fillForm(['etiqueta' => 'FACTURACION'])
            ->call('create')
            ->assertHasFormErrors(['etiqueta']);
    }

    public function test_editing_changes_permissions_immediately_and_keeps_internal_name(): void
    {
        $user = User::factory()->empresa()->create()->assignRole('facturacion');
        $this->assertFalse($user->can('productos.ver'));
        $role = Role::findByName('facturacion');

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet(['permisos.ordenes' => ['oc.ver', 'oc.facturar'], 'permisos.clientes' => ['clientes.ver']])
            ->fillForm([
                'etiqueta' => 'Facturación y caja',
                'permisos.clientes' => [],
                'permisos.productos' => ['productos.gestionar'],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertFormSet(['permisos.productos' => ['productos.ver', 'productos.gestionar']]);

        $role->refresh();
        $this->assertSame('facturacion', $role->name);
        $this->assertSame('Facturación y caja', $role->etiqueta);
        $this->assertPermissions(['listas.ver', 'oc.ver', 'oc.facturar', 'productos.ver', 'productos.gestionar'], $role);
        $this->assertTrue($user->fresh()->can('productos.ver'));
        $this->assertFalse($user->fresh()->can('clientes.ver'));
    }

    public function test_a_user_with_several_roles_adds_up_their_permissions(): void
    {
        $user = User::factory()->empresa()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['roles' => Role::whereIn('name', ['facturacion', 'despacho'])->pluck('id')->all()])
            ->call('save')
            ->assertHasNoFormErrors();

        $user = $user->fresh();
        $this->assertTrue($user->can('oc.facturar'));
        $this->assertTrue($user->can('oc.despachar'));
        $this->assertFalse($user->can('oc.producir'));
        $this->assertFalse($user->can('oc.aprobar'));
    }

    public function test_seeding_again_keeps_edited_roles_and_adds_only_new_permissions(): void
    {
        $jefe = Role::findByName('jefe_comercial');
        $jefe->update(['etiqueta' => 'Jefatura']);
        $jefe->syncPermissions(['clientes.ver']);
        Role::create(['name' => 'contabilidad'])->givePermissionTo('oc.ver');
        // Simula un permiso que todavía no existía en esta instalación.
        Permission::findByName('oc.aprobar')->delete();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame('Jefatura', $jefe->fresh()->etiqueta);
        $this->assertPermissions(['clientes.ver', 'oc.aprobar'], $jefe->fresh());
        $this->assertPermissions(['oc.ver'], Role::findByName('contabilidad'));
        $this->assertPermissions(array_keys(Access::PERMISSIONS), Role::findByName('gerente'));
    }

    public function test_only_unused_custom_roles_can_be_deleted(): void
    {
        $custom = Role::create(['name' => 'contabilidad']);
        $user = User::factory()->empresa()->create()->assignRole($custom);

        $this->assertFalse($this->admin->can('delete', Role::findByName('despacho')));
        $this->assertFalse($this->admin->can('delete', $custom));

        $user->removeRole($custom);
        Livewire::test(ListRoles::class)->callTableAction('delete', $custom);
        $this->assertModelMissing($custom);
    }

    public function test_default_roles_cannot_be_deleted_by_any_path(): void
    {
        $this->assertFalse($this->admin->can('deleteAny', Role::class));

        foreach (array_keys(Access::ROLES) as $name) {
            $role = Role::findByName($name);
            $this->assertFalse($this->admin->can('delete', $role));
            Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])->assertActionHidden('delete');
        }

        $this->expectException(LogicException::class);
        Role::findByName('gerente')->delete();
    }

    public function test_superusuario_is_never_locked_out(): void
    {
        Role::findByName('it')->syncPermissions([]);
        $this->admin->assignRole('it');

        $this->get(RoleResource::getUrl('index'))->assertOk();
        $this->assertTrue($this->admin->fresh()->can('roles.gestionar'));
    }

    public function test_only_a_superusuario_can_edit_or_name_another(): void
    {
        $gerente = User::factory()->empresa()->create()->assignRole('gerente');
        $empleado = User::factory()->empresa()->create();
        $this->actingAs($gerente);

        $this->get(UserResource::getUrl('edit', ['record' => $this->admin]))->assertForbidden();

        Livewire::test(EditUser::class, ['record' => $empleado->getRouteKey()])
            ->fillForm(['tipo_usuario' => UserType::Superusuario->value])
            ->call('save')
            ->assertHasFormErrors(['tipo_usuario']);
    }

    public function test_it_role_and_users_are_locked_for_everyone_but_it(): void
    {
        $itRole = Role::findByName('it');
        $it = User::factory()->empresa()->create()->assignRole('it');
        $superIt = User::factory()->superusuario()->create()->assignRole('it');
        $empleado = User::factory()->empresa()->create();
        $gerente = User::factory()->empresa()->create()->assignRole('gerente');

        foreach ([$gerente, $this->admin] as $actor) {
            $this->actingAs($actor);
            $this->get(RoleResource::getUrl('edit', ['record' => $itRole]))->assertForbidden();
            $this->get(UserResource::getUrl('edit', ['record' => $it]))->assertForbidden();
            $this->get(UserResource::getUrl('edit', ['record' => $superIt]))->assertForbidden();

            Livewire::test(EditUser::class, ['record' => $empleado->getRouteKey()])
                ->fillForm(['roles' => [$itRole->id]])
                ->call('save');
            $this->assertFalse($empleado->fresh()->isIt());

            Livewire::test(CreateUser::class)
                ->fillForm([
                    'name' => 'Intruso',
                    'email' => "intruso{$actor->id}@ejemplo.com",
                    'password' => 'clave-segura-123',
                    'tipo_usuario' => UserType::Empresa->value,
                    'roles' => [$itRole->id],
                ])
                ->call('create');
            $this->assertFalse((bool) User::where('email', "intruso{$actor->id}@ejemplo.com")->first()?->isIt());
        }
    }

    public function test_it_can_manage_it_role_and_users(): void
    {
        $itRole = Role::findByName('it');
        $it = User::factory()->empresa()->create()->assignRole('it');
        $superIt = User::factory()->superusuario()->create()->assignRole('it');
        $empleado = User::factory()->empresa()->create();
        $this->actingAs($it);

        Livewire::test(EditUser::class, ['record' => $empleado->getRouteKey()])
            ->fillForm(['roles' => [$itRole->id]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($empleado->fresh()->isIt());

        Livewire::test(EditUser::class, ['record' => $superIt->getRouteKey()])
            ->fillForm(['name' => 'Nombre nuevo'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Nombre nuevo', $superIt->fresh()->name);
        $this->assertTrue($superIt->fresh()->isSuperusuario());

        // Aunque se desmarque todo, IT conserva la gestión de usuarios y roles.
        Livewire::test(EditRole::class, ['record' => $itRole->getRouteKey()])
            ->fillForm(array_fill_keys(array_map(fn (string $grupo): string => "permisos.{$grupo}", array_keys(Access::GROUPS)), []))
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertPermissions(Access::GROUPS['acceso']['permisos'], $itRole->fresh());
    }

    public function test_superusuario_can_name_the_first_it_only_when_none_is_active(): void
    {
        $empleado = User::factory()->empresa()->create();
        User::factory()->empresa()->create(['status' => UserStatus::Inactivo])->assignRole('it');

        Livewire::test(EditUser::class, ['record' => $empleado->getRouteKey()])
            ->fillForm(['roles' => [Role::findByName('it')->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($empleado->fresh()->isIt());
        $this->assertFalse($this->admin->fresh()->canManageIt());
    }

    /** @param list<string> $expected */
    private function assertPermissions(array $expected, Role $role): void
    {
        $this->assertEqualsCanonicalizing($expected, $role->permissions()->pluck('name')->all());
    }
}
