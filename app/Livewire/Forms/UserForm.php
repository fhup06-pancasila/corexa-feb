<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserForm extends Form
{
    public ?User $user = null;

    public $name = '';
    public $identifier = '';
    public $email = '';
    public $prodi_id = null;
    public $role_id = '';
    public $password = '';
    public $password_confirmation = '';

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'identifier' => ['required', 'string', 'max:255', Rule::unique('users', 'identifier')->ignore($this->user)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user)],
            'prodi_id' => 'nullable|integer|exists:prodis,id',
            'role_id' => 'required|integer|exists:roles,id',
            'password' => $this->user ? 'nullable|confirmed' : ['required', 'confirmed', Password::defaults()],
        ];
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
        $this->name = $user->name;
        $this->identifier = $user->identifier;
        $this->email = $user->email;
        $this->prodi_id = $user->prodi_id;
        $this->role_id = $user->roles->first()->id ?? '';
    }

    public function resetForm(): void
    {
        $this->reset();
    }

    public function store(UserService $userService): void
    {
        $validated = $this->validate();
        $role = \Spatie\Permission\Models\Role::findById($validated['role_id']);
        $userService->createUser($validated, $role->name);
    }

    public function update(): void
    {
        $validated = $this->validate();

        $this->user->update([
            'name' => $validated['name'],
            'identifier' => $validated['identifier'],
            'email' => $validated['email'],
            'prodi_id' => $validated['prodi_id'],
        ]);

        if (!empty($validated['password'])) {
            $this->user->update(['password' => \Illuminate\Support\Facades\Hash::make($validated['password'])]);
        }

        $role = \Spatie\Permission\Models\Role::findById($validated['role_id']);
        $this->user->syncRoles([$role->name]);
    }
}
