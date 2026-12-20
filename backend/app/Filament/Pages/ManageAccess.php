<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagesPeople;
use App\Services\Access;
use App\Services\Permissions as Grants;
use App\Support\AccessCatalog;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class ManageAccess extends Page
{
    use ManagesPeople, WithPagination;

    protected string $view = 'filament.pages.manage-access';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public string $tab = 'roles';

    #[Locked]
    public array $original = [];

    #[Locked]
    public string $dialog = '';

    #[Locked]
    public ?int $labelId = null;

    #[Locked]
    public ?string $reviewVersion = null;

    #[Locked]
    public array $impact = [];

    #[Locked]
    public bool $editing = false;

    public string $roleName = '';

    public string $roleDescription = '';

    public string $roleIcon = 'shield';

    public string $roleColor = 'blue';

    public array $keys = [];

    public array $initialKeys = [];

    public string $reason = '';

    public string $permissionLabel = '';

    public string $permissionDescription = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(['roles.manage', 'permissions.manage', 'users.assign_roles', 'users.view']) ?? false;
    }

    public function getTitle(): string
    {
        return __('access.title');
    }

    public function mount(): void
    {
        $this->selectDefault();
        if (request()->query('tab') === 'people') {
            $this->tab = 'people';
            $id = request()->integer('person');
            if ($id && $id !== auth()->id()) {
                $this->personOpen($id);
            }
        }
    }

    private function selectDefault(): void
    {
        $roles = AccessCatalog::roles();
        $this->chooseRole(($roles->firstWhere('built_in', false) ?? $roles->first())->id);
    }

    public function chooseRole(int $id): void
    {
        $role = DB::table('roles')->find($id);
        if (! $role) {
            $this->selectDefault();
            $this->addError('role', __('access.missing'));

            return;
        }
        $keys = DB::table('role_permissions')->where('role_id', $id)->join('permissions', 'permission_id', '=', 'permissions.id')->orderBy('key')->pluck('key')->all();
        $this->original = (array) $role + ['keys' => $keys];
        $this->keys = $keys;
        $this->closeDialog();
    }

    public function switchTab(string $tab): void
    {
        abort_unless(in_array($tab, ['people', 'roles'], true), 404);
        $this->resetPeople();
        $this->discardRole();
        $this->tab = $tab;
    }

    public function viewMembers(): void
    {
        $this->switchTab('people');
        $this->roleFilter = (string) $this->original['id'];
    }

    public function discardRole(): void
    {
        $this->chooseRole($this->original['id']);
    }

    public function closeDialog(): void
    {
        $this->reset('dialog', 'reviewVersion', 'impact', 'editing', 'reason', 'labelId', 'permissionLabel', 'permissionDescription', 'initialKeys',
            'roleName', 'roleDescription', 'roleIcon', 'roleColor');
        $this->resetValidation();
    }

    public function showHelp(): void
    {
        $this->closeDialog();
        $this->dialog = 'help';
    }

    public function openRole(string $action): void
    {
        abort_unless(in_array($action, ['create', 'duplicate', 'edit', 'delete'], true), 404);
        $this->closeDialog();
        if (in_array($action, ['edit', 'delete'], true)) {
            $this->verifyCurrent();
        }
        if ($action === 'duplicate' || $action === 'edit') {
            $this->roleName = $this->original['name'];
            $this->roleDescription = $this->original['description'];
            $this->roleColor = $this->original['color'];
            $this->roleIcon = $this->original['icon'];
            if ($action === 'duplicate') {
                $this->roleName = __('access.copy', ['name' => $this->roleName]);
                $this->initialKeys = array_values(array_intersect($this->original['keys'], array_keys(Grants::STAFF)));
            }
        }
        $this->editing = $action === 'edit';
        $this->dialog = $action;
    }

    private function validateReason(): void
    {
        $this->validate(['reason' => 'required|string|max:1000'], ['reason.*' => __('access.reason_error')]);
    }

    public function createRole(): void
    {
        abort_unless(in_array($this->dialog, ['create', 'duplicate'], true), 403);
        $this->validateReason();
        $this->validate(['initialKeys' => 'array', 'initialKeys.*' => ['string', 'distinct', Rule::in(array_keys(Grants::STAFF))]]);
        $selection = $this->initialKeys;
        $id = Access::create(auth()->user(), $this->roleName, $this->roleDescription, $this->reason, $this->roleIcon, $this->roleColor);
        $this->switchTab('roles');
        $this->chooseRole($id);
        $this->dispatch('role-created');
        $this->notifySuccess('created');
        if ($selection) {
            $this->keys = $selection;
            $this->reviewRole();
        }
    }

    private function verifyCurrent(): void
    {
        $current = Access::role($this->original['id']);
        if (array_intersect_key($this->original, $current) != $current) {
            throw ValidationException::withMessages(['preview' => __('access.stale')]);
        }
    }

    private function proposal(): array
    {
        $this->verifyCurrent();
        $o = $this->original;

        return Access::previewRole(auth()->user(), $o['id'], $this->editing ? $this->roleName : $o['name'],
            $this->editing ? $this->roleDescription : $o['description'], $this->keys,
            $this->editing ? $this->roleIcon : $o['icon'], $this->editing ? $this->roleColor : $o['color']);
    }

    private function version(array $proposal): string
    {
        return hash('sha256', json_encode($proposal, JSON_THROW_ON_ERROR));
    }

    public function reviewRole(): void
    {
        $this->resetValidation();
        $proposal = $this->proposal();
        if ($proposal['before'] == $proposal['after']) {
            throw ValidationException::withMessages(['preview' => __('access.no_changes')]);
        }
        $this->reviewVersion = $this->version($proposal);
        $this->showImpact($proposal, 1);
        $this->dialog = 'review';
    }

    private function showImpact(array $proposal, int $page): void
    {
        $data = AccessCatalog::impact($proposal);
        $total = count($data['members']);
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($page, $pages));
        $data['members'] = array_slice($data['members'], ($page - 1) * 20, 20);
        $this->impact = $data + compact('total', 'pages', 'page') + ['after' => $proposal['after']];
    }

    private function confirmedProposal(): array
    {
        if ($this->dialog !== 'review' || ! $this->reviewVersion || $this->version($proposal = $this->proposal()) !== $this->reviewVersion) {
            throw ValidationException::withMessages(['preview' => __('access.review_again')]);
        }

        return $proposal;
    }

    public function impactPage(int $page): void
    {
        $this->showImpact($this->confirmedProposal(), $page);
    }

    public function backToDraft(): void
    {
        if ($this->editing) {
            $this->dialog = 'edit';
            $this->reset('reviewVersion', 'impact');
            $this->resetValidation();
        } else {
            $this->closeDialog();
        }
    }

    public function saveRole(): void
    {
        $proposal = $this->confirmedProposal();
        $this->validateReason();
        $data = $proposal['after'];
        Access::edit(auth()->user(), $data['id'], $data['name'], $data['description'], $data['keys'], $this->reason, $proposal, $data['icon'], $data['color']);
        $this->chooseRole($data['id']);
        $this->notifySuccess('saved');
    }

    public function deleteRole(): void
    {
        abort_unless($this->dialog === 'delete', 403);
        $this->validateReason();
        DB::transaction(function () {
            Access::lock();
            $this->verifyCurrent();
            Access::delete(auth()->user(), $this->original['id'], $this->reason);
        });
        $this->selectDefault();
        $this->notifySuccess('deleted');
    }

    public function openCatalog(): void
    {
        $this->closeDialog();
        $this->dialog = 'catalog';
    }

    public function editLabel(int $id): void
    {
        Gate::authorize('permissions.manage');
        $permission = DB::table('permissions')->find($id);
        abort_unless($permission, 404);
        $this->closeDialog();
        $this->labelId = $id;
        $this->permissionLabel = $permission->label;
        $this->permissionDescription = $permission->description;
        $this->dialog = 'label';
    }

    public function saveLabel(): void
    {
        abort_unless($this->dialog === 'label' && $this->labelId !== null, 403);
        $this->validateReason();
        Access::describe(auth()->user(), $this->labelId, trim($this->permissionLabel), trim($this->permissionDescription), $this->reason);
        $this->openCatalog();
        $this->notifySuccess('label_saved');
    }

    private function notifySuccess(string $message): void
    {
        Notification::make()->title(__("access.$message"))->success()->send();
    }

    protected function getViewData(): array
    {
        $permissions = DB::table('permissions')->orderBy('label')->get();
        $permissionLabels = AccessCatalog::labels($permissions);
        $data = compact('permissionLabels');
        if ($this->tab === 'people') {
            $data += $this->peopleData();
        } else {
            $roles = AccessCatalog::roles();
            $groups = AccessCatalog::groups($permissionLabels, $this->original['built_in'] && $this->original['name'] === 'Member');
            $data += compact('roles', 'groups');
        }
        if ($this->dialog === 'catalog') {
            $sources = DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_id')->orderBy('name')->get()->groupBy('permission_id');
            $data += compact('permissions', 'sources');
        }
        if (in_array($this->dialog, ['create', 'duplicate'], true)) {
            $data['available'] = AccessCatalog::groups($permissionLabels, selectableOnly: true);
        }

        return $data;
    }
}
