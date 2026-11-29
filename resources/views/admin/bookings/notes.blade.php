@extends("layouts.admin")
@section("content")
    @php
        $canEditNotes = auth()->user()->hasPermissionTo('bookings.update');
        $stageInfo = $booking->stage_info;
        $imagesTotal = $notes->sum(fn ($n) => $n->images->count());
        $sources = [
            \App\Models\User::class       => ['label' => 'الداشبورد', 'class' => 'src-dash',  'icon' => 'fa-desktop'],
            \App\Models\Agent::class      => ['label' => 'مندوب',     'class' => 'src-agent', 'icon' => 'fa-user-tie'],
            \App\Models\Superagent::class => ['label' => 'مشرف',      'class' => 'src-super', 'icon' => 'fa-user-shield'],
        ];
    @endphp

    <div class="container-fluid lft-simple-page bn-page">

        {{-- Header --}}
        <div class="bn-hero">
            <div class="bn-hero-main">
                <div class="bn-hero-icon"><i class="fas fa-sticky-note"></i></div>
                <div>
                    <h1 class="bn-title">ملاحظات الحجز</h1>
                    <div class="bn-sub">
                        <span class="bn-chip"><i class="fas fa-hashtag"></i> حجز {{ $booking->booking_number ?? $booking->id }}</span>
                        @if ($booking->company?->name)
                            <span class="bn-chip"><i class="fas fa-building"></i> {{ $booking->company->name }}</span>
                        @endif
                        @if ($booking->factory?->name)
                            <span class="bn-chip"><i class="fas fa-industry"></i> {{ $booking->factory->name }}</span>
                        @endif
                        <span class="badge {{ $stageInfo['badge'] }} badge-custom"><i class="{{ $stageInfo['icon'] }}"></i> {{ $stageInfo['label'] }}</span>
                    </div>
                </div>
            </div>
            <div class="bn-hero-side">
                <div class="bn-stat"><strong>{{ $notes->count() }}</strong><span>ملاحظة</span></div>
                <div class="bn-stat"><strong>{{ $imagesTotal }}</strong><span>صورة</span></div>
                <a href="{{ route('bookings.index') }}" class="btn btn-light bn-back"><i class="fas fa-arrow-right"></i> رجوع للحجوزات</a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger bn-alert">
                <ul class="mb-0 pr-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="bn-layout {{ $canEditNotes ? '' : 'bn-layout-single' }}">

            {{-- Composer --}}
            @if ($canEditNotes)
                <aside class="bn-composer">
                    <form action="{{ route('bookings.booking_notes.store', $booking->id) }}" method="POST" enctype="multipart/form-data" id="bnForm">
                        @csrf
                        <div class="bn-card-head"><i class="fas fa-plus-circle"></i> إضافة ملاحظة جديدة</div>

                        <label for="note_text" class="bn-label">نص الملاحظة</label>
                        <textarea name="notes" id="note_text" rows="5" maxlength="5000" class="form-control bn-textarea"
                            placeholder="اكتب الملاحظة هنا...">{{ old('notes') }}</textarea>
                        <div class="bn-counter"><span id="bnCount">0</span> / 5000</div>

                        <label class="bn-label">صور مرفقة <small>(اختياري — حتى 10 صور)</small></label>
                        <label for="note_images" class="bn-drop" id="bnDrop">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <span>اضغط لاختيار الصور أو اسحبها هنا</span>
                        </label>
                        <input type="file" name="images[]" id="note_images" accept="image/*" multiple hidden>
                        <div class="bn-previews" id="bnPreviews"></div>

                        <button type="submit" class="btn btn-primary btn-block bn-submit" id="bnSubmit">
                            <i class="fas fa-save"></i> حفظ الملاحظة
                        </button>
                    </form>
                </aside>
            @endif

            {{-- Notes list --}}
            <section class="bn-list">
                @if ($notes->isNotEmpty())
                    <div class="bn-filters" id="bnFilters">
                        <button type="button" class="bn-filter active" data-filter="all">الكل <b>{{ $notes->count() }}</b></button>
                        @foreach ($sources as $type => $meta)
                            @php $c = $notes->where('attacher_type', $type)->count(); @endphp
                            @if ($c > 0)
                                <button type="button" class="bn-filter" data-filter="{{ $meta['class'] }}">
                                    <i class="fas {{ $meta['icon'] }}"></i> {{ $meta['label'] }} <b>{{ $c }}</b>
                                </button>
                            @endif
                        @endforeach
                    </div>
                @endif

                @forelse ($notes as $note)
                    @php
                        $meta = $sources[$note->attacher_type] ?? ['label' => 'أخرى', 'class' => 'src-other', 'icon' => 'fa-user'];
                        $name = $note->attacher_name;
                        $initial = mb_substr(trim($name) !== '' && $name !== '—' ? trim($name) : '؟', 0, 1);
                    @endphp
                    <article class="bn-note {{ $meta['class'] }}" data-src="{{ $meta['class'] }}">
                        <header class="bn-note-head">
                            <div class="bn-avatar">{{ $initial }}</div>
                            <div class="bn-note-who">
                                <div class="bn-name">{{ $name }}</div>
                                <div class="bn-meta">
                                    <span class="bn-src"><i class="fas {{ $meta['icon'] }}"></i> {{ $meta['label'] }}</span>
                                    <span class="bn-dot">•</span>
                                    <span title="{{ $note->created_at?->format('Y-m-d H:i') }}">
                                        {{ $note->created_at?->format('Y-m-d H:i') ?? '—' }}
                                        @if ($note->created_at)
                                            ({{ $note->created_at->diffForHumans() }})
                                        @endif
                                    </span>
                                </div>
                            </div>
                            @if ($canEditNotes)
                                <form action="{{ route('bookings.booking_notes.destroy', [$booking->id, $note->id]) }}" method="POST"
                                    onsubmit="return confirm('هل تريد حذف هذه الملاحظة؟');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="bn-del" title="حذف الملاحظة"><i class="fas fa-trash"></i></button>
                                </form>
                            @endif
                        </header>

                        @if (filled($note->notes))
                            <p class="bn-text">{{ $note->notes }}</p>
                        @endif

                        @if ($note->images->isNotEmpty())
                            <div class="bn-gallery">
                                @foreach ($note->images as $image)
                                    <a href="{{ $image->image }}" class="bn-thumb" data-full="{{ $image->image }}" target="_blank" rel="noopener">
                                        <img src="{{ $image->image }}" alt="صورة الملاحظة" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="bn-empty">
                        <i class="far fa-sticky-note"></i>
                        <div>لا توجد ملاحظات على هذا الحجز بعد</div>
                        @if ($canEditNotes)<small>أضف أول ملاحظة من النموذج</small>@endif
                    </div>
                @endforelse
            </section>
        </div>
    </div>

    {{-- Lightbox --}}
    <div class="bn-lightbox" id="bnLightbox" hidden>
        <button type="button" class="bn-lb-close" aria-label="إغلاق">&times;</button>
        <img src="" alt="">
    </div>
@endsection

@push('css')
<style>
    .bn-page { direction: rtl; }
    .bn-hero {
        display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between;
        background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
        color: #fff; border-radius: 16px; padding: 22px 26px; margin-bottom: 20px;
        box-shadow: 0 10px 28px rgba(37, 99, 235, .25);
    }
    .bn-hero-main { display: flex; gap: 16px; align-items: center; }
    .bn-hero-icon {
        width: 56px; height: 56px; border-radius: 16px; background: rgba(255,255,255,.18);
        display: flex; align-items: center; justify-content: center; font-size: 26px; color: #fde68a;
    }
    .bn-title { font-size: 22px; font-weight: 800; margin: 0 0 8px; color: #fff; }
    .bn-sub { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .bn-chip {
        background: rgba(255,255,255,.16); border-radius: 999px; padding: 4px 12px; font-size: 13px; font-weight: 600;
    }
    .bn-chip i { opacity: .8; margin-left: 4px; }
    .bn-hero-side { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
    .bn-stat {
        background: rgba(255,255,255,.14); border-radius: 12px; padding: 8px 18px; text-align: center; min-width: 74px;
    }
    .bn-stat strong { display: block; font-size: 22px; line-height: 1.2; }
    .bn-stat span { font-size: 12px; opacity: .85; }
    .bn-back { border-radius: 10px; font-weight: 700; }

    .bn-alert { border-radius: 12px; }

    .bn-layout { display: grid; grid-template-columns: 360px 1fr; gap: 20px; align-items: start; }
    .bn-layout-single { grid-template-columns: 1fr; }
    @media (max-width: 991px) { .bn-layout { grid-template-columns: 1fr; } }

    .bn-composer, .bn-note, .bn-empty {
        background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 14px; color: var(--text-primary, #0f172a);
    }
    .bn-composer { padding: 18px; position: sticky; top: 90px; }
    .bn-card-head { font-weight: 800; font-size: 16px; margin-bottom: 14px; }
    .bn-card-head i { color: #2563eb; margin-left: 6px; }
    .bn-label { display: block; font-weight: 700; font-size: 13px; margin: 12px 0 6px; color: var(--text-secondary, #475569); }
    .bn-label small { font-weight: 500; color: var(--text-muted, #64748b); }
    .bn-textarea { border-radius: 10px; resize: vertical; min-height: 120px; }
    .bn-counter { text-align: left; font-size: 12px; color: var(--text-muted, #64748b); margin-top: 4px; direction: ltr; }
    .bn-drop {
        display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center;
        border: 2px dashed var(--border-color, #cbd5e1); border-radius: 12px; padding: 18px 10px; cursor: pointer;
        color: var(--text-muted, #64748b); transition: .2s; margin: 0;
    }
    .bn-drop i { font-size: 28px; color: #2563eb; }
    .bn-drop:hover, .bn-drop.drag { border-color: #2563eb; background: rgba(37, 99, 235, .06); }
    .bn-previews { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 10px; }
    .bn-prev { position: relative; aspect-ratio: 1; border-radius: 10px; overflow: hidden; border: 1px solid var(--border-color, #e2e8f0); }
    .bn-prev img { width: 100%; height: 100%; object-fit: cover; }
    .bn-prev button {
        position: absolute; top: 3px; left: 3px; width: 22px; height: 22px; border: 0; border-radius: 50%;
        background: rgba(15, 23, 42, .75); color: #fff; font-size: 14px; line-height: 1; cursor: pointer;
    }
    .bn-submit { margin-top: 16px; border-radius: 10px; font-weight: 800; padding: 10px; }

    .bn-list { min-width: 0; }
    .bn-filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
    .bn-filter {
        border: 1px solid var(--border-color, #e2e8f0); background: var(--bg-card, #fff); color: var(--text-secondary, #475569);
        border-radius: 999px; padding: 6px 14px; font-size: 13px; font-weight: 700; cursor: pointer; transition: .15s;
    }
    .bn-filter b { background: var(--bg-card-hover, #f1f5f9); border-radius: 999px; padding: 0 8px; margin-right: 4px; }
    .bn-filter.active { background: #2563eb; border-color: #2563eb; color: #fff; }
    .bn-filter.active b { background: rgba(255,255,255,.25); color: #fff; }

    .bn-note { padding: 16px 18px; margin-bottom: 14px; border-right: 5px solid #94a3b8; transition: box-shadow .2s; }
    .bn-note:hover { box-shadow: 0 6px 20px rgba(15, 23, 42, .08); }
    .bn-note.src-dash  { border-right-color: #2563eb; }
    .bn-note.src-agent { border-right-color: #f59e0b; }
    .bn-note.src-super { border-right-color: #10b981; }
    .bn-note-head { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
    .bn-avatar {
        width: 42px; height: 42px; border-radius: 50%; background: #94a3b8; color: #fff; font-weight: 800; font-size: 18px;
        display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .src-dash .bn-avatar  { background: #2563eb; }
    .src-agent .bn-avatar { background: #f59e0b; }
    .src-super .bn-avatar { background: #10b981; }
    .bn-note-who { flex: 1; min-width: 0; }
    .bn-name { font-weight: 800; }
    .bn-meta { font-size: 12px; color: var(--text-muted, #64748b); display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .bn-src { font-weight: 700; }
    .src-dash .bn-src  { color: #2563eb; }
    .src-agent .bn-src { color: #d97706; }
    .src-super .bn-src { color: #059669; }
    .bn-del {
        border: 0; background: rgba(239, 68, 68, .1); color: #ef4444; width: 34px; height: 34px; border-radius: 10px; cursor: pointer;
    }
    .bn-del:hover { background: #ef4444; color: #fff; }
    .bn-text { white-space: pre-line; line-height: 1.9; margin: 0 0 12px; font-size: 15px; word-break: break-word; }
    .bn-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px; }
    .bn-thumb { display: block; aspect-ratio: 4 / 3; border-radius: 10px; overflow: hidden; border: 1px solid var(--border-color, #e2e8f0); }
    .bn-thumb img { width: 100%; height: 100%; object-fit: cover; transition: transform .25s; }
    .bn-thumb:hover img { transform: scale(1.06); }

    .bn-empty { text-align: center; padding: 60px 20px; color: var(--text-muted, #64748b); }
    .bn-empty i { font-size: 54px; opacity: .45; margin-bottom: 10px; display: block; }
    .bn-empty div { font-weight: 700; font-size: 16px; }

    .bn-lightbox {
        position: fixed; inset: 0; background: rgba(2, 6, 23, .88); z-index: 99999; display: flex;
        align-items: center; justify-content: center; padding: 30px;
    }
    .bn-lightbox[hidden] { display: none; }
    .bn-lightbox img { max-width: 100%; max-height: 100%; border-radius: 10px; box-shadow: 0 20px 60px rgba(0,0,0,.5); }
    .bn-lb-close {
        position: absolute; top: 18px; left: 24px; background: none; border: 0; color: #fff; font-size: 40px; line-height: 1; cursor: pointer;
    }
</style>
@endpush

@push('js')
<script>
(function () {
    // Character counter
    var ta = document.getElementById('note_text');
    var cnt = document.getElementById('bnCount');
    if (ta && cnt) {
        var upd = function () { cnt.textContent = ta.value.length; };
        ta.addEventListener('input', upd); upd();
    }

    // Image picker with previews (keeps a File list we can edit)
    var input = document.getElementById('note_images');
    var drop = document.getElementById('bnDrop');
    var previews = document.getElementById('bnPreviews');
    var files = [];
    function sync() {
        if (!input) return;
        var dt = new DataTransfer();
        files.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
        previews.innerHTML = '';
        files.forEach(function (f, i) {
            var box = document.createElement('div');
            box.className = 'bn-prev';
            var img = document.createElement('img');
            img.src = URL.createObjectURL(f);
            var rm = document.createElement('button');
            rm.type = 'button'; rm.innerHTML = '&times;'; rm.title = 'إزالة';
            rm.onclick = function () { files.splice(i, 1); sync(); };
            box.appendChild(img); box.appendChild(rm); previews.appendChild(box);
        });
    }
    function addFiles(list) {
        Array.prototype.forEach.call(list, function (f) {
            if (f.type.indexOf('image/') === 0 && files.length < 10) files.push(f);
        });
        sync();
    }
    if (input) {
        input.addEventListener('change', function () { addFiles(input.files); });
        ['dragenter', 'dragover'].forEach(function (ev) {
            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag'); });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag'); });
        });
        drop.addEventListener('drop', function (e) { addFiles(e.dataTransfer.files); });
    }

    // Prevent double submit
    var form = document.getElementById('bnForm');
    if (form) {
        form.addEventListener('submit', function () {
            var b = document.getElementById('bnSubmit');
            if (b) { b.disabled = true; b.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...'; }
        });
    }

    // Filters
    var filters = document.getElementById('bnFilters');
    if (filters) {
        filters.addEventListener('click', function (e) {
            var btn = e.target.closest('.bn-filter');
            if (!btn) return;
            filters.querySelectorAll('.bn-filter').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var f = btn.getAttribute('data-filter');
            document.querySelectorAll('.bn-note').forEach(function (n) {
                n.style.display = (f === 'all' || n.getAttribute('data-src') === f) ? '' : 'none';
            });
        });
    }

    // Lightbox
    var lb = document.getElementById('bnLightbox');
    var lbImg = lb.querySelector('img');
    document.addEventListener('click', function (e) {
        var a = e.target.closest('.bn-thumb');
        if (a) { e.preventDefault(); lbImg.src = a.getAttribute('data-full'); lb.hidden = false; return; }
        if (e.target === lb || e.target.closest('.bn-lb-close')) { lb.hidden = true; lbImg.src = ''; }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { lb.hidden = true; lbImg.src = ''; } });
})();
</script>
@endpush
