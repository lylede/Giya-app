@extends('layouts.admin')
@section('title', 'Certificate template')
@section('page-title', 'Transaction Management')
@section('page-subtitle', 'The Pilgrim Certificate a full stamp card can give')

@section('content')
@include('admin.partials.money-tabs', ['tab' => 'stamps'])

<a class="pp-back" href="{{ route('admin.transactions', ['view' => 'stamps']) }}"><i class="bi bi-chevron-left"></i> Stamp card rewards</a>

<div class="card adm-panel">
    <div class="pl-head">
        <div>
            <h2 class="dm-panel-title">Certificate template</h2>
            <p class="pl-sub">The wording on every Pilgrim Certificate. These fill in by themselves:
                <code>:name</code> the pilgrim, <code>:card</code> the card number, <code>:churches</code> churches visited,
                <code>:trips</code> pilgrimages completed, <code>:date</code> the day it was given.
                The preview below changes as you type, with sample details.</p>
        </div>
        <a class="btn btn-outline" href="{{ route('admin.certificate.preview') }}" target="_blank" rel="noopener"><i class="bi bi-eye"></i> Open print preview</a>
    </div>

    <form method="POST" action="{{ route('admin.certificate.save') }}" class="cert-form" id="certForm">
        @csrf @method('PATCH')
        <div class="dm-row">
            <div class="field"><label class="dm-label" for="cHeading">Heading</label>
                <input id="cHeading" name="heading" class="giya-input" maxlength="60" required value="{{ old('heading', $tpl['heading']) }}" data-live="heading"></div>
            <div class="field"><label class="dm-label" for="cIntro">Line above the name</label>
                <input id="cIntro" name="intro" class="giya-input" maxlength="80" required value="{{ old('intro', $tpl['intro']) }}" data-live="intro"></div>
        </div>
        <div class="field"><label class="dm-label" for="cBody">Text under the name</label>
            <textarea id="cBody" name="body" class="giya-input" rows="2" maxlength="400" required data-live="body">{{ old('body', $tpl['body']) }}</textarea></div>
        <div class="dm-row">
            <div class="field is-wide"><label class="dm-label" for="cVerse">Bible verse (optional)</label>
                <input id="cVerse" name="verse" class="giya-input" maxlength="200" value="{{ old('verse', $tpl['verse']) }}" data-live="verse"></div>
            <div class="field"><label class="dm-label" for="cRef">Verse reference</label>
                <input id="cRef" name="verse_ref" class="giya-input" maxlength="40" value="{{ old('verse_ref', $tpl['verse_ref']) }}" data-live="verse_ref"></div>
        </div>
        <div class="dm-row">
            <div class="field"><label class="dm-label" for="cSigner">Signed by</label>
                <input id="cSigner" name="signer" class="giya-input" maxlength="60" value="{{ old('signer', $tpl['signer']) }}" data-live="signer"></div>
            <div class="field"><label class="dm-label" for="cRole">Their role</label>
                <input id="cRole" name="signer_role" class="giya-input" maxlength="60" value="{{ old('signer_role', $tpl['signer_role']) }}" data-live="signer_role"></div>
        </div>
        @if ($errors->any())<p class="field-error">{{ $errors->first() }}</p>@endif
        <div class="sc-foot">
            <span class="sc-now">Changes apply to every certificate, including ones already given.</span>
            <button type="submit" class="btn btn-primary">Save template</button>
        </div>
    </form>
</div>

<div class="card adm-panel cert-preview-card">
    <h2 class="dm-panel-title">Preview</h2>
    {{-- The real certificate page with sample details; typing updates it live. --}}
    <iframe class="cert-preview" id="certFrame" src="{{ route('admin.certificate.preview', ['embed' => 1]) }}" title="Certificate preview"></iframe>
</div>

@push('scripts')
<script>
(function () {
    // The preview's sample details, to fill the placeholders as the admin types.
    const sample = {{ \Illuminate\Support\Js::from(['name' => $sample['name'], 'card' => $sample['card'], 'churches' => $sample['churches'], 'trips' => $sample['trips'], 'date' => $sample['date']]) }};
    const fill = t => t.replace(/:(name|card|churches|trips|date)\b/g, (m, k) => sample[k]);
    const frame = document.getElementById('certFrame');
    function update(input) {
        const doc = frame.contentDocument;
        const target = doc && doc.querySelector('[data-cert="' + input.dataset.live + '"]');
        if (!target) return;
        target.textContent = fill(input.value);
        if (input.dataset.live === 'verse') target.closest('.verse').hidden = !input.value.trim();
    }
    const inputs = document.querySelectorAll('[data-live]');
    inputs.forEach(i => i.addEventListener('input', () => update(i)));
    // After a reload with unsaved edits (a mistake to fix), show them too.
    frame.addEventListener('load', () => inputs.forEach(update));
})();
</script>
@endpush
@endsection
