<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Services\AssignmentReview;
use App\Services\Permissions;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait ManagesPeople
{
    public string $peopleSearch = '';

    public string $roleFilter = '';

    public string $peopleDepartment = '';

    public string $peopleStatus = '';

    public bool $peopleExpired = false;

    #[Locked]
    public ?int $personId = null;

    #[Locked]
    public ?array $personReview = null;

    public array $personChanges = [];

    public string $personReason = '';

    public string $personExpiry = '';

    public function updatedManagesPeople(string $field): void
    {
        if ($field === 'roleFilter') {
            $this->peopleExpired = false;
        }
        if (in_array($field, ['peopleSearch', 'roleFilter', 'peopleDepartment', 'peopleStatus', 'peopleExpired'], true)) {
            $this->resetPage('peoplePage');
        }
    }

    public function resetPeople(): void
    {
        $this->reset('peopleSearch', 'roleFilter', 'peopleDepartment', 'peopleStatus', 'peopleExpired');
        $this->resetPage('peoplePage');
        $this->personClose();
    }

    public function personOpen(int $id): void
    {
        Gate::authorize('users.assign_roles');
        if (auth()->id() === $id) {
            throw ValidationException::withMessages(['member' => __('people.self')]);
        }
        $this->personClose();
        $this->personId = User::findOrFail($id)->id;
    }

    public function personClose(): void
    {
        $this->reset('personId', 'personChanges', 'personReason', 'personExpiry');
        $this->personBack();
    }

    public function personBack(): void
    {
        $this->personReview = null;
        $this->resetValidation();
    }

    private function personForReview(): User
    {
        Gate::authorize('users.assign_roles');
        $this->resetValidation();
        $this->validate(['personReason' => 'required|string|max:1000'], ['personReason.*' => __('access.reason_error')]);

        return User::findOrFail($this->personId);
    }

    public function personPreview(): void
    {
        $this->personReview = AssignmentReview::preview(auth()->user(), $this->personForReview(), $this->personChanges, $this->personExpiry, $this->personReason);
    }

    public function personSave(): void
    {
        AssignmentReview::save(auth()->user(), $this->personForReview(), $this->personChanges, $this->personExpiry, $this->personReason, $this->personReview);
        $this->personClose();
        Notification::make()->title(__('people.saved'))->success()->send();
    }

    protected function peopleData(): array
    {
        Gate::authorize('users.view');
        Gate::authorize('users.assign_roles');
        $at = now();
        $expired = DB::table('user_roles')->where('ends_at', '<=', $at)->where('role_id', (int) $this->roleFilter);
        $showExpiredFilter = $this->roleFilter !== '' && ($this->peopleExpired || $expired->exists());
        $filteredRoles = $this->peopleExpired ? $expired : Permissions::assignments($at)->where('role_id', (int) $this->roleFilter);
        $input = trim($this->peopleSearch);
        $query = User::query()
            ->when($input !== '', fn ($q) => $q->where(fn ($names) => $names->whereLike('name', "%$input%")->orWhere('university_id', $input)))
            ->when($this->peopleDepartment !== '', fn ($q) => $q->where('department', $this->peopleDepartment))
            ->when($this->roleFilter !== '', fn ($q) => $q->whereIn('id', $filteredRoles->select('user_id')));
        match ($this->peopleStatus) {
            'active' => $query->active(),
            'departed' => $query->whereNull('verified_at')->whereNull('suspended_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            default => null,
        };
        $people = $query->orderBy('name')->orderBy('id')->paginate(10, pageName: 'peoplePage');
        $peopleRoles = DB::table('roles')->orderBy('name')->pluck('name', 'id');
        $peopleDepartments = DB::table('departments')->orderBy('name')->pluck('name');
        $peopleAssigned = Permissions::assignments($at)->whereIn('user_id', $people->modelKeys())
            ->orderBy('role_id')->get(['user_id', 'role_id'])->groupBy('user_id');
        $person = $this->personId ? User::findOrFail($this->personId) : null;
        $personActive = $person ? Permissions::rolesFor($person->id) : [];
        $personHistory = $person ? DB::table('user_roles')->where('user_id', $person->id)->pluck('ends_at', 'role_id') : collect();
        $personEffective = $person ? Permissions::effective($person, $personActive) : [];

        return compact('people', 'showExpiredFilter', 'peopleRoles', 'peopleDepartments', 'peopleAssigned', 'person', 'personActive', 'personHistory', 'personEffective');
    }
}
