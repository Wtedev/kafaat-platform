@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'name',
    'id' => null,
    'value' => null,
    'placeholder' => 'اكتب الرسالة هنا…',
    'groupButton' => false,
])

@php
    $fieldId = $id ?? $name;
    $initial = \App\Support\EmailRichText::sanitize($value) ?? '';
@endphp

<x-staff-ui.field :label="$label" :hint="$hint" :error="$error" :for="$fieldId.'-editor'">
    <div class="sui-rte" data-sui-rte data-group-marker="{{ \App\Support\ProgramApprovalMail::GROUP_BUTTON_MARKER }}">
        <div class="sui-rte__toolbar" role="toolbar" aria-label="أدوات التنسيق">
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-cmd="undo" title="تراجع (Ctrl+Z)"><i data-lucide="undo-2"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="redo" title="إعادة (Ctrl+Y)"><i data-lucide="redo-2"></i></button>
            </div>
            <div class="sui-rte__group">
                <select class="sui-rte__select" data-block title="نوع النص">
                    <option value="p">نص عادي</option>
                    <option value="h2">عنوان رئيسي</option>
                    <option value="h3">عنوان فرعي</option>
                </select>
                <select class="sui-rte__select" data-size title="حجم الخط">
                    <option value="">الحجم</option>
                    <option value="2">صغير</option>
                    <option value="3">عادي</option>
                    <option value="4">كبير</option>
                    <option value="5">كبير جداً</option>
                </select>
            </div>
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-cmd="bold" title="عريض (Ctrl+B)"><i data-lucide="bold"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="italic" title="مائل (Ctrl+I)"><i data-lucide="italic"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="underline" title="تسطير (Ctrl+U)"><i data-lucide="underline"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="strikeThrough" title="يتوسطه خط"><i data-lucide="strikethrough"></i></button>
            </div>
            <div class="sui-rte__group">
                <label class="sui-rte__btn sui-rte__color" title="لون النص">
                    <i data-lucide="baseline"></i>
                    <span class="sui-rte__swatch" data-swatch="fore" style="background:#335483"></span>
                    <input type="color" value="#335483" data-color="foreColor" aria-label="لون النص">
                </label>
                <label class="sui-rte__btn sui-rte__color" title="لون التظليل">
                    <i data-lucide="highlighter"></i>
                    <span class="sui-rte__swatch" data-swatch="back" style="background:#fff3bf"></span>
                    <input type="color" value="#fff3bf" data-color="hiliteColor" aria-label="لون التظليل">
                </label>
            </div>
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-cmd="justifyRight" title="محاذاة لليمين"><i data-lucide="align-right"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="justifyCenter" title="توسيط"><i data-lucide="align-center"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="justifyLeft" title="محاذاة لليسار"><i data-lucide="align-left"></i></button>
            </div>
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-cmd="insertUnorderedList" title="قائمة نقطية"><i data-lucide="list"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="insertOrderedList" title="قائمة مرقّمة"><i data-lucide="list-ordered"></i></button>
                <button type="button" class="sui-rte__btn" data-quote title="اقتباس / صندوق مميّز"><i data-lucide="quote"></i></button>
            </div>
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-link title="إضافة رابط"><i data-lucide="link"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="unlink" title="إزالة الرابط"><i data-lucide="unlink"></i></button>
                <button type="button" class="sui-rte__btn" data-cmd="insertHorizontalRule" title="خط فاصل"><i data-lucide="minus"></i></button>
                @if ($groupButton)
                    <button type="button" class="sui-rte__btn sui-rte__btn--text" data-group-insert title="يضع زر الانضمام للمجموعة في هذا المكان بدل آخر الرسالة"><i data-lucide="users"></i><span>زر المجموعة</span></button>
                @endif
            </div>
            <div class="sui-rte__group">
                <button type="button" class="sui-rte__btn" data-cmd="removeFormat" title="مسح التنسيق"><i data-lucide="remove-formatting"></i></button>
                <button type="button" class="sui-rte__btn" data-source title="عرض كود HTML"><i data-lucide="code"></i></button>
            </div>
        </div>
        <div class="sui-rte__editor" id="{{ $fieldId }}-editor" contenteditable="true" dir="rtl" role="textbox" aria-multiline="true" data-placeholder="{{ $placeholder }}" @if ($label) aria-label="{{ $label }}" @endif></div>
        <textarea class="sui-rte__source" id="{{ $fieldId }}" name="{{ $name }}" dir="ltr" spellcheck="false" hidden {{ $attributes }}>{{ $initial }}</textarea>
    </div>
</x-staff-ui.field>
