<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\Exam;
use App\Services\ExamService;
use Illuminate\Validation\Rule;

class ExamForm extends Form
{
    public ?Exam $exam = null;

    public $title = '';
    public $description = '';
    public $prodi_id = '';
    public $duration_minutes = Exam::DURATION_MINUTES;
    public $passing_grade = 75;
    public $start_time = '';
    public $end_time = '';
    public $certificate_template_id = null;

    // Ini adalah "resep" soal
    public $rules = [];

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'prodi_id' => 'required|integer|exists:prodis,id',
            'duration_minutes' => ['required', 'integer', Rule::in([Exam::DURATION_MINUTES])],
            'passing_grade' => 'required|integer|min:0|max:100',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'certificate_template_id' => 'nullable|integer|exists:certificate_templates,id',
            'rules' => 'required|array|min:1',
            'rules.*.subject_id' => 'required|integer|exists:subjects,id',
            'rules.*.question_count' => 'required|integer|min:1',
        ];
    }

    // Metode withValidator() DIHAPUS karena menyebabkan Fatal Error.
    // Logika validasi kustom dipindahkan ke komponen.

    public function setExam(Exam $exam): void
    {
        $this->exam = $exam;
        $this->title = $exam->title;
        $this->description = $exam->description;
        $this->prodi_id = $exam->prodi_id;
        $this->duration_minutes = $exam->duration_minutes;
        $this->passing_grade = $exam->passing_grade;
        $this->start_time = $exam->start_time->format('Y-m-d\TH:i');
        $this->end_time = $exam->end_time->format('Y-m-d\TH:i');
        $this->certificate_template_id = $exam->certificate_template_id;

        $this->rules = $exam->rules->map(fn ($rule) => [
            'subject_id' => $rule->subject_id,
            'question_count' => $rule->question_count,
        ])->toArray();
    }

    public function resetForm(): void
    {
        $this->reset();
        $this->rules = [['subject_id' => '', 'question_count' => 10]];
    }

    public function store(ExamService $examService): void
    {
        $validated = $this->all(); // Ambil semua data form
        $examService->createExam($validated, $validated['rules'], auth()->user());
    }

    public function update(ExamService $examService): void
    {
        $validated = $this->all(); // Ambil semua data form
        $examService->updateExam($this->exam, $validated, $validated['rules']);
    }
}

