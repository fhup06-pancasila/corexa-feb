<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\Subject;
use Illuminate\Validation\Rule;

class SubjectForm extends Form
{
    public ?Subject $subject = null;

    public $name = '';
    public $code = '';

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:255', Rule::unique('subjects', 'code')->ignore($this->subject)],
        ];
    }

    public function setSubject(Subject $subject): void
    {
        $this->subject = $subject;
        $this->name = $subject->name;
        $this->code = $subject->code;
    }

    public function resetForm(): void
    {
        $this->reset();
    }

    public function store(): void
    {
        $this->validate();
        Subject::create($this->all());
    }

    public function update(): void
    {
        $this->validate();
        $this->subject->update($this->all());
    }
}
