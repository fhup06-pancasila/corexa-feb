<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\Prodi;
use Illuminate\Validation\Rule;

class ProdiForm extends Form
{
    public ?Prodi $prodi = null;

    public $name = '';
    public $faculty = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('prodis', 'name')->ignore($this->prodi)],
            'faculty' => 'required|string|max:255',
        ];
    }

    public function setProdi(Prodi $prodi): void
    {
        $this->prodi = $prodi;
        $this->name = $prodi->name;
        $this->faculty = $prodi->faculty;
    }

    public function resetForm(): void
    {
        $this->reset();
    }

    public function store(): void
    {
        $this->validate();
        Prodi::create($this->all());
    }

    public function update(): void
    {
        $this->validate();
        $this->prodi->update($this->all());
    }
}
