<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Services\ExamAttemptService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;

new #[Layout('layouts.exam')] class extends Component
{
    public Exam $exam;
    public ExamAttempt $attempt;
    public Collection $questions;

    public int $currentQuestionIndex = 0;
    public ?Question $currentQuestion;

    public array $studentAnswers = [];
    public array $markedForReview = [];
    public int $timeLeft;
    public ?int $deadlineMs = null;
    public int $serverNowMs;
    public int $violationCount = 0;

    /**
     * Nilai awal untuk x-data dan tidak boleh berubah setelah mount(). Bila isi atribut x-data
     * berubah saat Livewire merender ulang, Alpine membuat ulang state: timer di layar membeku
     * dan tombol di halaman memakai state lama.
     */
    #[Locked]
    public array $initialState = [];

    public function mount(Exam $exam, ExamAttemptService $examAttemptService): void
    {
        $this->exam = $exam;
        $user = Auth::user();

        $this->attempt = $examAttemptService->resumeOrStartAttempt($exam, $user);
        $this->attempt = $examAttemptService->finishExpiredAttempt($this->attempt);

        if ($this->attempt->status !== 'in_progress') {
            $this->redirectRoute('mahasiswa.exams.result', ['attempt' => $this->attempt->id], navigate: true);
            return;
        }

        $this->questions = $this->attempt->questions;

        if ($this->questions->isEmpty()) {
            abort(422, 'Sesi ujian tidak memiliki soal.');
        }

        $this->studentAnswers = $this->attempt->answers()->pluck('question_option_id', 'question_id')->toArray();
        $this->violationCount = $this->attempt->violation_count ?? 0;

        $timeState = $examAttemptService->timeState($this->attempt);
        $this->timeLeft = $timeState['remaining_seconds'];
        $this->deadlineMs = $timeState['deadline_ms'];
        $this->serverNowMs = $timeState['server_now_ms'];
        $this->initialState = [
            'timeLeft' => $this->timeLeft,
            'deadlineMs' => $this->deadlineMs,
            'serverNowMs' => $this->serverNowMs,
            'violationCount' => $this->violationCount,
            'started' => $this->attempt->started_at !== null,
            'answers' => $this->studentAnswers,
        ];

        $this->setCurrentQuestion();
    }

    public function setCurrentQuestion(): void
    {
        if (isset($this->questions[$this->currentQuestionIndex])) {
            $this->currentQuestion = $this->questions[$this->currentQuestionIndex];
            $this->currentQuestion->setRelation(
                'options',
                app(ExamAttemptService::class)->orderedOptions($this->attempt, $this->currentQuestion)
            );
        } else {
            $this->currentQuestion = null;
        }
    }

    /**
     * Menjaga sesi login tetap aktif selama mahasiswa menunggu di halaman instruksi.
     */
    #[Renderless]
    public function heartbeat(): bool
    {
        return true;
    }

    public function beginExam(ExamAttemptService $examAttemptService): array
    {
        $this->authorizeAttempt();
        $this->attempt = $examAttemptService->beginAttempt($this->attempt);

        return $examAttemptService->timeState($this->attempt);
    }

    public function syncTime(ExamAttemptService $examAttemptService): array
    {
        $this->authorizeAttempt();
        $this->attempt->refresh();

        if ($this->attempt->status !== 'in_progress') {
            $this->redirectRoute('mahasiswa.exams.result', ['attempt' => $this->attempt->id], navigate: true);
        }

        return $examAttemptService->timeState($this->attempt);
    }

    public function finishAtDeadline(ExamAttemptService $examAttemptService, array $pending = []): ?array
    {
        $this->authorizeAttempt();
        $this->attempt = $examAttemptService->finishExpiredAttempt($this->attempt, $pending);

        if ($this->attempt->status !== 'in_progress') {
            $this->redirectRoute('mahasiswa.exams.result', ['attempt' => $this->attempt->id], navigate: true);
            return null;
        }

        return $examAttemptService->timeState($this->attempt);
    }

    private function authorizeAttempt(): void
    {
        abort_unless($this->attempt->user_id === Auth::id() && $this->attempt->exam_id === $this->exam->id, 403);
    }

    /** Konfirmasi berisi jawaban yang berlaku di server, yang dapat berbeda bila permintaan ini usang. */
    public function saveAnswer(ExamAttemptService $examAttemptService, int $questionId, int $optionId, ?int $revision = null): array
    {
        $this->authorizeAttempt();
        $answer = $examAttemptService->saveAnswer($this->attempt, $questionId, $optionId, $revision);
        $this->studentAnswers[$questionId] = $answer->question_option_id;

        return [
            'accepted' => (int) $answer->question_option_id === $optionId,
            'option_id' => (int) $answer->question_option_id,
            'revision' => $answer->client_revision,
            'server_now_ms' => now()->getTimestampMs(),
        ];
    }

    public function goToQuestion(int $index): void
    {
        if ($index >= 0 && $index < $this->questions->count()) {
            $this->currentQuestionIndex = $index;
            $this->setCurrentQuestion();
        }
    }

    public function nextQuestion(): void
    {
        $this->goToQuestion($this->currentQuestionIndex + 1);
    }

    public function previousQuestion(): void
    {
        $this->goToQuestion($this->currentQuestionIndex - 1);
    }

    public function toggleMarkForReview(int $questionId): void
    {
        if (isset($this->markedForReview[$questionId])) {
            unset($this->markedForReview[$questionId]);
        } else {
            $this->markedForReview[$questionId] = true;
        }
    }

    public function violationOccurred(ExamAttemptService $examAttemptService, string $cause, string $eventToken, array $pending = []): array
    {
        $this->authorizeAttempt();
        $result = $examAttemptService->recordViolation($this->attempt, $cause, $eventToken, $pending);
        $this->attempt = $result['attempt'];
        $this->violationCount = (int) $this->attempt->violation_count;

        if ($this->attempt->status !== 'in_progress') {
            $this->redirectRoute('mahasiswa.exams.result', ['attempt' => $this->attempt->id], navigate: true);
        }

        return ['count' => $this->violationCount, 'recorded' => $result['recorded']];
    }

    public function confirmSubmission(): void
    {
        $this->dispatch('open-modal', 'confirm-submit-modal');
    }

    public function submitExam(ExamAttemptService $examAttemptService): void
    {
        $this->authorizeAttempt();
        $finalAttempt = $examAttemptService->submitAndCalculateScore($this->attempt);
        $this->dispatch('close-modal', 'confirm-submit-modal');
        $this->redirectRoute('mahasiswa.exams.result', ['attempt' => $finalAttempt->id], navigate: true);
    }
}; ?>

<div x-data="{
    timeLeft: @js($initialState['timeLeft']),
    deadlineMs: @js($initialState['deadlineMs']),
    serverOffsetMs: @js($initialState['serverNowMs']) - Date.now(),
    timerInterval: null,
    syncInterval: null,
    syncInFlight: false,
    expiryRequested: false,
    starting: false,
    securityInitialized: false,
    fullscreenArmed: false,
    violationPending: false,
    leavingPage: false,
    hiddenTimer: null,
    fullscreenTimer: null,
    isLocked: false,
    warningMessage: '',
    violationCount: @js($initialState['violationCount']),
    examStarted: @js($initialState['started']),
    selectedAnswers: { ...@js($initialState['answers']) },
    confirmedAnswers: { ...@js($initialState['answers']) },
    pendingAnswers: {},
    pendingRevisions: {},
    lastRevision: 0,
    conflictMessage: '',
    offline: typeof navigator !== 'undefined' && navigator.onLine === false,
    savePromise: null,
    saveStatus: Object.keys(@js($initialState['answers'])).length ? 'saved' : 'idle',
    submitting: false,
    submitError: '',
    sessionExpired: false,
    heartbeatInterval: null,
    serverCalls: [],
    serverCallId: 0,
    stopServerHooks: [],
    storageKey: 'corexa-exam-pending-' + @js($attempt->id),

    init() {
        this.watchServerFailures();
        this.connectionLostHandler = () => { this.offline = true; };
        window.addEventListener('offline', this.connectionLostHandler);
        this.connectionRestoredHandler = () => {
            this.offline = false;
            if (Object.keys(this.pendingAnswers).length) this.flushAnswers();
        };
        window.addEventListener('online', this.connectionRestoredHandler);
        this.sessionExpiredHandler = (event) => {
            event.preventDefault();
            this.handleSessionExpired();
        };
        window.addEventListener('corexa:session-expired', this.sessionExpiredHandler);
        this.heartbeatInterval = setInterval(() => {
            if (!this.examStarted && !this.sessionExpired) $wire.heartbeat().catch(() => {});
        }, 300000);
        if (this.examStarted) {
            this.restorePendingAnswers();
            this.isLocked = true;
            this.warningMessage = 'Ujian masih berlangsung. Masuk kembali ke mode layar penuh untuk melanjutkan.';
            this.initTimer();
            this.initSecurity();
            this.syncTime();
        }
    },

    // Promise $wire di Livewire 3 tidak pernah ditolak saat permintaan gagal. Tanpa pengawasan ini
    // satu kegagalan jaringan membuat simpan ulang, sinkronisasi waktu, dan submit menunggu selamanya.
    watchServerFailures() {
        if (typeof Livewire === 'undefined') return;
        this.stopServerHooks.push(Livewire.hook('commit', ({ component, commit, fail }) => {
            if (component.id !== $wire.__instance?.id) return;
            const sent = this.serverCalls.filter(call => !call.sent
                && commit.calls.some(item => item.method === call.method));
            sent.forEach(call => { call.sent = true; });
            fail(() => sent.forEach(call => call.reject(new Error('Permintaan ke server gagal.'))));
        }));
        // Status gagal ditampilkan di halaman ujian, bukan sebagai jendela galat di atas soal.
        this.stopServerHooks.push(Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (this.examStarted && status !== 401 && status !== 419) preventDefault();
            });
        }));
    },

    callServer(method, ...params) {
        return new Promise((resolve, reject) => {
            const id = ++this.serverCallId;
            const done = () => { this.serverCalls = this.serverCalls.filter(item => item.id !== id); };
            this.serverCalls.push({ id, method, sent: false, reject: error => { done(); reject(error); } });
            $wire[method](...params).then(
                value => { done(); resolve(value); },
                error => { done(); reject(error); }
            );
        });
    },

    async startExam() {
        if (this.starting || this.examStarted) return;
        this.starting = true;
        const fullscreenPromise = this.enterFullscreen();

        try {
            const state = await this.callServer('beginExam');
            if (!state) return;
            this.applyTimeState(state);
            this.examStarted = state.started;
            if (this.examStarted) {
                this.initTimer();
                this.initSecurity();
                if (!(await fullscreenPromise)) {
                    this.isLocked = true;
                    this.warningMessage = 'Mode layar penuh belum aktif. Coba masuk kembali untuk melanjutkan ujian.';
                }
            }
        } catch (error) {
            alert('Gagal memulai ujian. Periksa koneksi lalu coba lagi.');
        } finally {
            this.starting = false;
        }
    },

    async enterFullscreen() {
        const elem = document.documentElement;
        try {
            if (document.fullscreenElement) return true;
            if (elem.requestFullscreen) {
                await elem.requestFullscreen();
            } else if (elem.webkitRequestFullscreen) {
                await elem.webkitRequestFullscreen();
            } else {
                return false;
            }
            this.fullscreenArmed = !!(document.fullscreenElement || document.webkitFullscreenElement);
            return this.fullscreenArmed;
        } catch (error) {
            return false;
        }
    },

    async resumeExam() {
        if (await this.enterFullscreen()) {
            this.isLocked = false;
            this.warningMessage = '';
        } else {
            this.warningMessage = 'Mode layar penuh gagal diaktifkan. Periksa izin browser lalu coba lagi.';
        }
    },

    handleSessionExpired() {
        if (this.sessionExpired) return;
        this.sessionExpired = true;
        this.persistPendingAnswers();
        clearInterval(this.syncInterval);
        clearInterval(this.heartbeatInterval);
        clearTimeout(this.hiddenTimer);
        clearTimeout(this.fullscreenTimer);
    },

    reloginToExam() {
        this.leavingPage = true;
        window.location.reload();
    },

    persistPendingAnswers() {
        try {
            if (Object.keys(this.pendingAnswers).length) {
                localStorage.setItem(this.storageKey, JSON.stringify(this.pendingAnswers));
                localStorage.setItem(this.storageKey + '-rev', JSON.stringify(this.pendingRevisions));
            } else {
                localStorage.removeItem(this.storageKey);
                localStorage.removeItem(this.storageKey + '-rev');
            }
        } catch (error) { /* Penyimpanan lokal tidak tersedia. */ }
    },

    restorePendingAnswers() {
        let stored = null;
        let revisions = {};
        try {
            stored = JSON.parse(localStorage.getItem(this.storageKey) || 'null');
            revisions = JSON.parse(localStorage.getItem(this.storageKey + '-rev') || 'null') || {};
        } catch (error) { stored = null; }
        if (!stored || typeof stored !== 'object') return;

        for (const [questionId, optionId] of Object.entries(stored)) {
            if (String(this.confirmedAnswers[questionId]) === String(optionId)) continue;
            this.selectedAnswers[questionId] = Number(optionId);
            this.pendingAnswers[questionId] = Number(optionId);
            // Revisi asli dipertahankan: jawaban yang lebih baru dari perangkat lain tetap menang.
            this.pendingRevisions[questionId] = Number(revisions[questionId]) || 1;
        }
        this.persistPendingAnswers();
        if (Object.keys(this.pendingAnswers).length) this.flushAnswers();
    },

    async handleViolation(cause) {
        if (this.sessionExpired) return;
        if (this.isLocked || this.violationPending || !this.examStarted || this.leavingPage) return;
        this.violationPending = true;
        this.isLocked = true;
        this.warningMessage = 'Memeriksa aktivitas ujian...';
        const token = `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
        try {
            if (this.pendingCount()) {
                await Promise.race([this.flushAnswers(), new Promise(resolve => setTimeout(resolve, 3000))]);
            }
            const result = await this.callServer('violationOccurred', cause, token, this.pendingSummary());
            if (!result) return;
            this.violationCount = result.count;
            this.warningMessage = `Anda keluar dari jendela atau mode layar penuh ujian. Kejadian ini dicatat (total ${result.count}) dan akan ditinjau pengawas. Ujian tetap berjalan, jadi segera lanjutkan.`;
        } catch (error) {
            this.warningMessage = 'Aktivitas belum dapat diperiksa. Periksa koneksi dan muat ulang halaman ujian.';
        } finally {
            this.violationPending = false;
        }
    },

    initSecurity() {
        if (this.securityInitialized) return;
        this.securityInitialized = true;

        this.visibilityViolationHandler = () => {
            if (document.hidden) {
                clearTimeout(this.fullscreenTimer);
                this.hiddenTimer = setTimeout(() => {
                    if (document.hidden && !this.leavingPage) this.handleViolation('tab_hidden');
                }, 1500);
            } else {
                clearTimeout(this.hiddenTimer);
            }
        };
        document.addEventListener('visibilitychange', this.visibilityViolationHandler);

        this.fullscreenHandler = () => {
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                this.fullscreenArmed = true;
                clearTimeout(this.fullscreenTimer);
                return;
            }
            if (!this.fullscreenArmed || document.hidden || this.leavingPage) return;
            this.fullscreenTimer = setTimeout(() => {
                if (document.visibilityState === 'visible' && document.hasFocus()
                    && !document.fullscreenElement && !document.webkitFullscreenElement) {
                    this.handleViolation('fullscreen_exit');
                }
            }, 1000);
        };
        document.addEventListener('fullscreenchange', this.fullscreenHandler);
        document.addEventListener('webkitfullscreenchange', this.fullscreenHandler);
        this.pageHideHandler = () => {
            this.leavingPage = true;
            clearTimeout(this.hiddenTimer);
            clearTimeout(this.fullscreenTimer);
        };
        window.addEventListener('pagehide', this.pageHideHandler);
        this.focusHandler = () => {
            if (this.examStarted && this.fullscreenArmed && !this.violationPending
                && !this.isLocked && !document.fullscreenElement && !document.webkitFullscreenElement) {
                this.isLocked = true;
                this.warningMessage = 'Mode layar penuh tidak aktif. Masuk kembali untuk melanjutkan ujian.';
            }
        };
        window.addEventListener('focus', this.focusHandler);
    },

    initTimer() {
        if (this.timerInterval) return;

        this.updateTimeLeft();
        this.timerInterval = setInterval(() => this.updateTimeLeft(), 1000);
        this.syncInterval = setInterval(() => this.syncTime(), 15000);
        this.visibilitySyncHandler = () => {
            if (!document.hidden) this.syncTime();
        };
        document.addEventListener('visibilitychange', this.visibilitySyncHandler);
    },

    applyTimeState(state) {
        this.serverOffsetMs = state.server_now_ms - Date.now();
        this.deadlineMs = state.deadline_ms;
        this.timeLeft = state.remaining_seconds;
        this.updateTimeLeft();
    },

    updateTimeLeft() {
        if (!this.examStarted || this.deadlineMs === null) return;

        this.timeLeft = Math.max(0, Math.ceil((this.deadlineMs - Date.now() - this.serverOffsetMs) / 1000));
        if (this.timeLeft === 0 && !this.expiryRequested) {
            this.expiryRequested = true;
            this.callServer('finishAtDeadline', this.pendingSummary())
                .then(state => {
                    if (state) this.applyTimeState(state);
                })
                .catch(() => { /* Coba lagi ketika koneksi tersedia. */ })
                .finally(() => { this.expiryRequested = false; });
        }
    },

    pendingCount() {
        return Object.keys(this.pendingAnswers).length;
    },

    pendingSummary() {
        return Object.entries(this.pendingAnswers).map(([questionId, optionId]) => ({
            question_id: Number(questionId),
            option_id: Number(optionId),
            revision: this.pendingRevisions[questionId] || null,
        }));
    },

    // Perkiraan waktu server saat peserta memilih, selalu naik di halaman ini.
    nextRevision() {
        this.lastRevision = Math.max(this.lastRevision + 1, Math.round(Date.now() + this.serverOffsetMs));
        return this.lastRevision;
    },

    async syncTime() {
        if (!this.examStarted || this.syncInFlight) return;
        this.syncInFlight = true;
        try {
            const state = await this.callServer('syncTime');
            if (state) this.applyTimeState(state);
            // Server terjangkau lagi: kirim ulang jawaban yang sempat gagal.
            if (this.pendingCount() && !this.savePromise) this.flushAnswers();
        } catch (error) {
            // Timer lokal tetap berjalan; sinkronisasi berikutnya akan mencoba lagi.
        } finally {
            this.syncInFlight = false;
        }
    },

    queueAnswer(questionId, optionId) {
        if (this.submitting) return;
        this.selectedAnswers[questionId] = optionId;
        this.pendingAnswers[questionId] = optionId;
        this.pendingRevisions[questionId] = this.nextRevision();
        this.conflictMessage = '';
        this.persistPendingAnswers();
        this.submitError = '';
        this.saveStatus = 'saving';
        this.flushAnswers();
    },

    async flushAnswers() {
        if (this.savePromise) return this.savePromise;
        if (!Object.keys(this.pendingAnswers).length) return true;

        this.saveStatus = 'saving';
        this.savePromise = (async () => {
            while (Object.keys(this.pendingAnswers).length) {
                const [questionId, optionId] = Object.entries(this.pendingAnswers)[0];
                const revision = this.pendingRevisions[questionId] || 1;
                try {
                    const ack = await this.callServer('saveAnswer', Number(questionId), Number(optionId), revision);
                    this.confirmedAnswers[questionId] = ack ? ack.option_id : Number(optionId);
                    if (ack) this.lastRevision = Math.max(this.lastRevision, ack.revision || 0);
                    if (this.pendingRevisions[questionId] === revision || !this.pendingRevisions[questionId]) {
                        delete this.pendingAnswers[questionId];
                        delete this.pendingRevisions[questionId];
                        this.persistPendingAnswers();
                        if (ack && !ack.accepted) {
                            this.selectedAnswers[questionId] = ack.option_id;
                            this.conflictMessage = 'Ada jawaban yang lebih baru dari tab atau perangkat lain, jadi jawaban itu yang dipakai. Pilih lagi bila ingin mengubahnya.';
                        }
                    }
                } catch (error) {
                    this.saveStatus = 'failed';
                    return false;
                }
            }
            this.saveStatus = 'saved';
            return true;
        })();

        try {
            return await this.savePromise;
        } finally {
            this.savePromise = null;
            if (Object.keys(this.pendingAnswers).length && this.saveStatus !== 'failed') {
                this.flushAnswers();
            }
        }
    },

    async submitPendingExam() {
        if (this.submitting) return;
        this.submitting = true;
        this.submitError = '';

        try {
            while (this.savePromise || Object.keys(this.pendingAnswers).length) {
                if (!(await this.flushAnswers())) {
                    this.submitError = 'Jawaban belum tersimpan. Periksa koneksi dan coba lagi.';
                    return;
                }
            }
            this.persistPendingAnswers();
            await this.callServer('submitExam');
        } catch (error) {
            this.submitError = 'Gagal menyelesaikan ujian. Coba lagi.';
        } finally {
            this.submitting = false;
        }
    },

    destroy() {
        this.stopServerHooks.forEach(stop => stop?.());
        clearInterval(this.timerInterval);
        clearInterval(this.syncInterval);
        clearInterval(this.heartbeatInterval);
        clearTimeout(this.hiddenTimer);
        clearTimeout(this.fullscreenTimer);
        if (this.sessionExpiredHandler) window.removeEventListener('corexa:session-expired', this.sessionExpiredHandler);
        if (this.visibilitySyncHandler) document.removeEventListener('visibilitychange', this.visibilitySyncHandler);
        if (this.visibilityViolationHandler) document.removeEventListener('visibilitychange', this.visibilityViolationHandler);
        if (this.fullscreenHandler) document.removeEventListener('fullscreenchange', this.fullscreenHandler);
        if (this.fullscreenHandler) document.removeEventListener('webkitfullscreenchange', this.fullscreenHandler);
        if (this.pageHideHandler) window.removeEventListener('pagehide', this.pageHideHandler);
        if (this.focusHandler) window.removeEventListener('focus', this.focusHandler);
        if (this.connectionLostHandler) window.removeEventListener('offline', this.connectionLostHandler);
        if (this.connectionRestoredHandler) window.removeEventListener('online', this.connectionRestoredHandler);
    },

    formatTime() {
        if (this.timeLeft < 0) return '00:00';
        const minutes = Math.floor(this.timeLeft / 60).toString().padStart(2, '0');
        const seconds = (this.timeLeft % 60).toString().padStart(2, '0');
        return `${minutes}:${seconds}`;
    }
}"
     @contextmenu="if (examStarted) $event.preventDefault()"
     @copy="if (examStarted) $event.preventDefault()"
     @paste="if (examStarted) $event.preventDefault()"
     @cut="if (examStarted) $event.preventDefault()">

    <!-- Sesi Login Berakhir -->
    <div x-show="sessionExpired" x-transition class="fixed inset-0 bg-black/80 flex items-center justify-center z-[60] p-4" style="display: none;" role="alertdialog" aria-modal="true">
        <div class="bg-white dark:bg-gray-800 border-l-8 border-amber-500 p-8 rounded-lg max-w-xl text-center shadow-2xl">
            <h3 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Sesi Login Berakhir</h3>
            <p class="mt-3 text-gray-600 dark:text-gray-400">
                Jawaban yang sudah tersimpan tetap aman dan waktu ujian dihitung oleh server.
                Jawaban yang belum sempat terkirim disimpan sementara di perangkat ini dan akan dikirim otomatis setelah Anda masuk kembali.
            </p>
            <p class="mt-2 text-gray-600 dark:text-gray-400">Silakan login kembali untuk melanjutkan ujian. Anda akan dibawa langsung ke halaman ujian ini.</p>
            <div class="mt-6">
                <x-primary-button type="button" @click="reloginToExam()" class="px-8 py-3 text-base">
                    Login Kembali &amp; Lanjutkan Ujian
                </x-primary-button>
            </div>
        </div>
    </div>

    <!-- Layar Terkunci Pelanggaran -->
    <div x-show="isLocked" x-transition class="fixed inset-0 bg-black/80 flex items-center justify-center z-50 p-4" style="display: none;">
        <div class="bg-white dark:bg-gray-800 border-l-8 border-red-500 p-8 rounded-lg max-w-xl text-center shadow-2xl">
            <div class="flex-shrink-0 mx-auto">
                <svg class="h-16 w-16 text-red-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" /></svg>
            </div>
            <div class="mt-4">
                <h3 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Pelanggaran Terdeteksi</h3>
                <p class="mt-2 text-lg text-gray-600 dark:text-gray-400" x-text="warningMessage"></p>
            </div>
            <div class="mt-6">
                <x-primary-button @click="resumeExam()" class="px-8 py-3 text-base">
                    Lanjutkan Ujian
                </x-primary-button>
            </div>
        </div>
    </div>

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ $exam->title }}
        </h2>
    </x-slot>

    <!-- Tampilan Ujian Utama -->
    <div x-show="examStarted" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" style="display: none;">
        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-12 gap-6">

                    <!-- Main Question Area (Kolom Kiri) -->
                    <div class="col-span-12 lg:col-span-8">
                        <div class="bg-white dark:bg-gray-800 shadow-lg sm:rounded-2xl">
                            @if($currentQuestion)
                                <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                                    <div class="flex justify-between items-center">
                                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                            Soal #{{ $currentQuestionIndex + 1 }}
                                        </h3>
                                        <button wire:click="toggleMarkForReview({{ $currentQuestion->id }})" class="flex items-center space-x-2 text-sm font-medium rounded-full px-3 py-1 transition {{ isset($markedForReview[$currentQuestion->id]) ? 'bg-yellow-100 text-yellow-800' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200' }}">
                                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0l2.77-.693a9 9 0 016.208.682l.108.054a9 9 0 006.086.71l3.114-.732a48.524 48.524 0 01-.005-10.499l-3.11.732a9 9 0 00-6.085-.711l-.108-.054a9 9 0 01-6.208-.682L3 4.5M3 15V4.5" /></svg>
                                            <span>{{ isset($markedForReview[$currentQuestion->id]) ? 'Hapus Tanda' : 'Tandai untuk Tinjauan' }}</span>
                                        </button>
                                    </div>
                                </div>

                                <div wire:key="question-{{ $currentQuestion->id }}" class="p-6">
                                    <div class="prose dark:prose-invert max-w-none text-lg leading-relaxed">
                                        {!! nl2br(e($currentQuestion->question_text)) !!}
                                    </div>
                                    <div class="mt-6 space-y-4">
                                        @foreach ($currentQuestion->options as $optionIndex => $option)
                                            <label for="option-{{ $option->id }}" class="flex items-center p-4 border border-gray-200 dark:border-gray-700 rounded-lg cursor-pointer transition hover:bg-gray-50 dark:hover:bg-gray-700 has-[:checked]:bg-indigo-50 has-[:checked]:border-indigo-500 dark:has-[:checked]:bg-indigo-900/50 dark:has-[:checked]:border-indigo-500">
                                                <input type="radio" id="option-{{ $option->id }}" x-bind:checked="String(selectedAnswers[{{ $currentQuestion->id }}]) === '{{ $option->id }}'" x-bind:disabled="submitting" x-on:change="queueAnswer({{ $currentQuestion->id }}, {{ $option->id }})" value="{{ $option->id }}" name="question_{{ $currentQuestion->id }}" class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:focus:ring-offset-gray-800">
                                                <span class="ml-4 text-gray-700 dark:text-gray-300">{{ chr(65 + $optionIndex) }}. {{ $option->option_text }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="mt-4 text-sm" aria-live="polite">
                                        <span x-show="saveStatus === 'saving'" class="text-amber-700 dark:text-amber-300">Menyimpan jawaban...</span>
                                        <span x-show="saveStatus === 'saved'" class="text-green-700 dark:text-green-300">Semua perubahan jawaban tersimpan.</span>
                                        <span x-show="saveStatus === 'failed'" class="text-red-700 dark:text-red-300">
                                            <span x-text="pendingCount()"></span> jawaban belum tersimpan di server.
                                            <button type="button" x-on:click="flushAnswers()" class="underline font-semibold">Coba lagi</button>
                                        </span>
                                        <p x-show="offline" style="display: none;" class="mt-2 text-red-700 dark:text-red-300">Koneksi internet terputus. Jawaban disimpan sementara di perangkat ini dan dikirim otomatis setelah koneksi pulih. Hanya jawaban yang sudah diterima server sebelum waktu habis yang dinilai.</p>
                                        <p x-show="conflictMessage" x-text="conflictMessage" style="display: none;" class="mt-2 text-amber-700 dark:text-amber-300"></p>
                                    </div>
                                </div>
                            @else
                                <div class="p-6 text-center text-gray-500 dark:text-gray-400">
                                    <p>Tidak dapat memuat soal.</p>
                                </div>
                            @endif

                            <div class="p-6 bg-gray-50 dark:bg-gray-900/50 sm:rounded-b-2xl flex justify-between items-center">
                                <x-secondary-button wire:click="previousQuestion" :disabled="$currentQuestionIndex === 0">
                                    &larr; Soal Sebelumnya
                                </x-secondary-button>

                                @if ($currentQuestionIndex < $questions->count() - 1)
                                    <x-primary-button wire:click="nextQuestion">
                                        Soal Berikutnya &rarr;
                                    </x-primary-button>
                                @else
                                    <x-danger-button wire:click="confirmSubmission">
                                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                        Selesaikan Ujian
                                    </x-danger-button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Navigation & Timer (Kolom Kanan) -->
                    <div class="col-span-12 lg:col-span-4 space-y-6">
                        <div class="bg-white dark:bg-gray-800 shadow-lg sm:rounded-2xl p-6 text-center sticky top-24">
                            <h3 class="text-lg font-medium text-gray-500 dark:text-gray-400">Sisa Waktu</h3>
                            <p x-text="formatTime()" class="text-5xl font-bold text-gray-900 dark:text-gray-100 mt-2" :class="{ 'text-red-500': timeLeft < 300 }"></p>
                        </div>

                        <div class="bg-white dark:bg-gray-800 shadow-lg sm:rounded-2xl p-6 sticky top-52">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4">Navigasi Soal</h3>
                            <div class="grid grid-cols-5 gap-2">
                                @foreach ($questions as $index => $q)
                                    <button wire:click="goToQuestion({{ $index }})" class="relative h-10 w-10 flex items-center justify-center font-bold rounded-md transition border-2
                                        @if ($currentQuestionIndex === $index)
                                            bg-indigo-600 text-white border-indigo-600
                                        @elseif (isset($studentAnswers[$q->id]))
                                            bg-green-100 text-green-800 border-green-200 dark:bg-green-900/50 dark:text-green-300 dark:border-green-700
                                        @else
                                            bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:bg-gray-100
                                        @endif
                                    ">
                                        {{ $index + 1 }}
                                        @if (isset($markedForReview[$q->id]))
                                            <span class="absolute -top-1 -right-1 block h-3 w-3 rounded-full bg-yellow-400 border-2 border-white"></span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                            <div class="mt-6 flex justify-center">
                                <x-danger-button wire:click="confirmSubmission" class="w-full justify-center py-3">
                                    <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    Selesaikan Ujian
                                </x-danger-button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tampilan Mulai Ujian (BARU) -->
    <div x-show="!examStarted" x-transition class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl p-8 text-center">
                <h3 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Instruksi Ujian</h3>
                <p class="mt-4 text-gray-600 dark:text-gray-400">
                    Anda akan memulai ujian <strong class="text-gray-800 dark:text-gray-200">{{ $exam->title }}</strong>.
                    Ujian ini akan berjalan dalam mode layar penuh untuk memastikan fokus dan integritas. Pastikan Anda sudah siap sebelum memulai.
                </p>
                <ul class="mt-6 text-left space-y-2 list-disc list-inside text-gray-600 dark:text-gray-400">
                    <li>Durasi ujian adalah <strong>{{ $exam->duration_minutes }} menit</strong>.</li>
                    <li>Total soal sebanyak <strong>{{ $questions->count() }} butir</strong>.</li>
                    <li>Klik kanan dan menyalin teks dinonaktifkan. Berpindah tab atau keluar dari mode layar penuh dapat tercatat sebagai pelanggaran.</li>
                    <li>Pelanggaran tidak mengakhiri ujian secara otomatis. Pengawas akan meninjaunya dan dapat memberi nilai 0.</li>
                </ul>
                <div class="mt-8">
                    <x-primary-button @click="startExam()" x-bind:disabled="starting" class="px-10 py-4 text-lg">
                        Mulai Ujian & Masuk Mode Layar Penuh
                    </x-primary-button>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit Confirmation Modal -->
    <x-modal name="confirm-submit-modal">
        <div class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                Konfirmasi Penyelesaian Ujian
            </h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Apakah Anda yakin ingin menyelesaikan ujian ini? Anda tidak akan dapat mengubah jawaban Anda setelah ini.
            </p>
            <p x-show="submitError" x-text="submitError" class="mt-3 text-sm text-red-700 dark:text-red-300" role="alert"></p>
            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">
                    Batal
                </x-secondary-button>
                <x-danger-button type="button" class="ms-3" x-on:click="submitPendingExam()" x-bind:disabled="submitting">
                    <span x-text="submitting ? 'Menyimpan dan menyelesaikan...' : 'Ya, Selesaikan'"></span>
                </x-danger-button>
            </div>
        </div>
    </x-modal>
</div>

