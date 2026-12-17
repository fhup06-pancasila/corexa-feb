const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const blade = fs.readFileSync(path.join(__dirname, '../../resources/views/livewire/pages/mahasiswa/take-exam.blade.php'), 'utf8');
const start = blade.indexOf('x-data="{') + 'x-data="'.length;
const end = blade.indexOf('\n}"', start) + 2;
assert.ok(start > 0 && end > start);
const expression = blade.slice(start, end).replace(/@js\(\$[^)]+\)/g, '0');

function setup(localStorage, ack, Livewire) {
    const documentListeners = new Map();
    const windowListeners = new Map();
    const timers = new Map();
    const recorded = [];
    const savedAnswers = [];
    const revisions = [];
    const finished = [];
    let nextTimer = 1;
    const document = {
        hidden: false,
        visibilityState: 'visible',
        fullscreenElement: null,
        webkitFullscreenElement: null,
        hasFocus: () => true,
        documentElement: { requestFullscreen: async () => { document.fullscreenElement = {}; } },
        addEventListener: (name, fn) => documentListeners.set(name, fn),
        removeEventListener: (name) => documentListeners.delete(name),
    };
    const window = {
        addEventListener: (name, fn) => windowListeners.set(name, fn),
        removeEventListener: (name) => windowListeners.delete(name),
    };
    const context = {
        document, window, Date, Math, JSON, Object, String, Number,
        ...(localStorage ? { localStorage } : {}),
        ...(Livewire ? { Livewire } : {}),
        navigator: { onLine: true },
        setTimeout: (fn) => { const id = nextTimer++; timers.set(id, fn); return id; },
        clearTimeout: (id) => timers.delete(id),
        setInterval: () => 0, clearInterval: () => {},
        $wire: {
            __instance: { id: 'ujian' },
            violationOccurred: async (cause) => { recorded.push(cause); return { count: recorded.length }; },
            saveAnswer: async (questionId, optionId, revision) => {
                savedAnswers.push([questionId, optionId]);
                revisions.push(revision);
                return ack ? ack(questionId, optionId, revision) : undefined;
            },
            syncTime: async () => null,
            finishAtDeadline: async (pending) => { finished.push(pending); return null; },
        },
    };
    const security = vm.runInNewContext(`(${expression})`, context);
    security.examStarted = true;
    security.initSecurity();
    const fire = (target, name) => (target === 'document' ? documentListeners : windowListeners).get(name)?.();
    const runTimers = () => { for (const [id, fn] of [...timers]) { timers.delete(id); fn(); } };
    return { security, document, recorded, savedAnswers, revisions, finished, fire, runTimers };
}

test('refresh membatalkan pemeriksaan tab tersembunyi', () => {
    const { document, recorded, fire, runTimers } = setup();
    document.hidden = true;
    fire('document', 'visibilitychange');
    fire('window', 'pagehide');
    runTimers();
    assert.equal(recorded.length, 0);
});

test('perubahan visibilitas singkat tidak mencatat pelanggaran', () => {
    const { document, recorded, fire, runTimers } = setup();
    document.hidden = true;
    fire('document', 'visibilitychange');
    document.hidden = false;
    fire('document', 'visibilitychange');
    runTimers();
    assert.equal(recorded.length, 0);
});

test('pindah tab dan keluar layar penuh bersamaan hanya mencatat satu kejadian', async () => {
    const { security, document, recorded, fire, runTimers } = setup();
    security.fullscreenArmed = true;
    document.hidden = true;
    document.visibilityState = 'hidden';
    fire('document', 'fullscreenchange');
    fire('document', 'visibilitychange');
    runTimers();
    await Promise.resolve();
    assert.deepEqual(recorded, ['tab_hidden']);
    document.hidden = false;
    document.visibilityState = 'visible';
    fire('document', 'fullscreenchange');
    runTimers();
    assert.equal(recorded.length, 1);
});

test('dialog sistem dan kegagalan layar penuh tidak mencatat pelanggaran', async () => {
    const { security, document, recorded, fire, runTimers } = setup();
    security.fullscreenArmed = true;
    document.hasFocus = () => false;
    fire('document', 'fullscreenchange');
    runTimers();
    assert.equal(recorded.length, 0);
    document.documentElement.requestFullscreen = async () => { throw new Error('denied'); };
    assert.equal(await security.enterFullscreen(), false);
    assert.equal(recorded.length, 0);
});

test('keluar dari layar penuh saat halaman fokus mencatat satu pelanggaran', async () => {
    const { security, recorded, fire, runTimers } = setup();
    security.fullscreenArmed = true;
    fire('document', 'fullscreenchange');
    runTimers();
    await Promise.resolve();
    assert.deepEqual(recorded, ['fullscreen_exit']);
});

test('klik kanan dibatasi tanpa pelanggaran dan tidak ada pencegahan scroll', () => {
    assert.match(blade, /@contextmenu="if \(examStarted\) \$event\.preventDefault\(\)"/);
    assert.doesNotMatch(blade, /@(wheel|scroll|touchmove)(?:\.|=)/);
    assert.match(blade, /Main Question Area[\s\S]*?class="col-span-12 lg:col-span-8"/);
    assert.doesNotMatch(blade.match(/Main Question Area[\s\S]*?Navigation & Timer/)?.[0] ?? '', /overflow-hidden/);
});

test('sesi berakhir menghentikan pencatatan pelanggaran dan menyimpan jawaban tertunda', async () => {
    const storage = new Map();
    const { security, document, recorded, fire, runTimers } = setup({
        getItem: (key) => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: (key) => storage.delete(key),
    });
    security.pendingAnswers = { 7: 3 };
    security.handleSessionExpired();
    assert.equal(security.sessionExpired, true);
    assert.equal(storage.get(security.storageKey), JSON.stringify({ 7: 3 }));

    document.hidden = true;
    fire('document', 'visibilitychange');
    runTimers();
    await Promise.resolve();
    assert.equal(recorded.length, 0);
});

test('jawaban tertunda dari penyimpanan lokal dikirim ulang setelah login kembali', async () => {
    const storage = new Map();
    const { security, savedAnswers } = setup({
        getItem: (key) => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: (key) => storage.delete(key),
    });
    storage.set(security.storageKey, JSON.stringify({ 5: 2, 6: 4 }));
    security.confirmedAnswers = { 6: 4 };
    security.selectedAnswers = { 6: 4 };
    security.pendingAnswers = {};
    security.restorePendingAnswers();
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(security.selectedAnswers[5], 2);
    assert.deepEqual(savedAnswers, [[5, 2]]);
    assert.equal(storage.has(security.storageKey), false);
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('setiap pilihan membawa revisi yang selalu naik', async () => {
    const { security, revisions } = setup();
    security.queueAnswer(1, 10);
    await settle();
    security.queueAnswer(1, 11);
    await settle();
    assert.equal(revisions.length, 2);
    assert.ok(revisions[1] > revisions[0]);
    assert.equal(security.pendingCount(), 0);
});

test('jawaban lama yang ditolak server memunculkan jawaban yang berlaku', async () => {
    const { security } = setup(undefined, () => ({ accepted: false, option_id: 12, revision: Date.now() + 60000 }));
    security.selectedAnswers = {};
    security.confirmedAnswers = {};
    security.queueAnswer(1, 10);
    await settle();
    assert.equal(security.selectedAnswers[1], 12);
    assert.equal(security.confirmedAnswers[1], 12);
    assert.match(security.conflictMessage, /lebih baru/);
    const rejected = security.lastRevision;
    assert.ok(security.nextRevision() > rejected);
});

test('jawaban tertunda dikirim ulang dengan revisi aslinya', async () => {
    const storage = new Map();
    const { security, revisions } = setup({
        getItem: (key) => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: (key) => storage.delete(key),
    });
    storage.set(security.storageKey, JSON.stringify({ 5: 2 }));
    storage.set(security.storageKey + '-rev', JSON.stringify({ 5: 12345 }));
    security.restorePendingAnswers();
    await settle();
    assert.deepEqual(revisions, [12345]);
    assert.equal(storage.size, 0);
});

test('waktu habis mengirim daftar jawaban yang belum tersimpan', async () => {
    const { security, finished } = setup();
    security.pendingAnswers = { 7: 3 };
    security.pendingRevisions = { 7: 99 };
    security.serverOffsetMs = 0;
    security.deadlineMs = Date.now() - 1000;
    security.updateTimeLeft();
    await settle();
    assert.equal(JSON.stringify(finished), JSON.stringify([[{ question_id: 7, option_id: 3, revision: 99 }]]));
});

test('permintaan yang gagal tanpa jawaban server dianggap gagal lalu dapat dicoba ulang', async () => {
    const hooks = {};
    let online = false;
    // Meniru Livewire 3: promise $wire tidak pernah ditolak ketika jaringan gagal.
    const { security, savedAnswers } = setup(undefined, (questionId, optionId, revision) => (online
        ? { accepted: true, option_id: optionId, revision }
        : new Promise(() => {})), { hook: (name, fn) => { hooks[name] = fn; return () => {}; } });
    security.selectedAnswers = {};
    security.confirmedAnswers = {};
    security.watchServerFailures();
    security.queueAnswer(1, 10);
    let failCommit;
    hooks.commit({ component: { id: 'ujian' }, commit: { calls: [{ method: 'saveAnswer' }] }, fail: (fn) => { failCommit = fn; } });
    failCommit();
    await settle();
    assert.equal(security.saveStatus, 'failed');
    assert.equal(security.pendingCount(), 1);
    assert.equal(security.serverCalls.length, 0);

    online = true;
    await security.syncTime();
    await settle();
    assert.equal(security.saveStatus, 'saved');
    assert.equal(security.pendingCount(), 0);
    assert.equal(savedAnswers.length, 2);
});
