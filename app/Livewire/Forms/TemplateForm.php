<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\CertificateTemplate;
use Illuminate\Validation\Rule;

class TemplateForm extends Form
{
    public ?CertificateTemplate $template = null;

    public $name = '';
    public $path = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('certificate_templates', 'name')->ignore($this->template)],
            'path' => 'required|string|max:255',
        ];
    }

    public function setTemplate(CertificateTemplate $template): void
    {
        $this->template = $template;
        $this->name = $template->name;
        $this->path = $template->path;
    }

    public function resetForm(): void
    {
        $this->reset();
    }

    public function store(): void
    {
        $this->validate();
        CertificateTemplate::create($this->all());
    }

    public function update(): void
    {
        $this->validate();
        $this->template->update($this->all());
    }
}
