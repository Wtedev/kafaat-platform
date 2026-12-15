@php
    use App\Services\StaffOperations\StaffOperationCatalog as Catalog;

    $tones = [
        'created' => 'success',
        'updated' => 'info',
        'deleted' => 'danger',
        'restored' => 'success',
        'export' => 'warning',
        'request' => 'info',
        'login' => 'muted',
        'logout' => 'muted',
    ];
@endphp

<x-staff-ui.layout :name="$staffName" :email="$staffEmail" crumb="سجل العمليات" :dashboard-active="false" active-nav="operations">
    <header class="sui-page-head sui-staff-head">
        <h1>سجل العمليات</h1>
    </header>

    <p class="sui-vol-note">
        <i data-lucide="info" class="sui-icon sui-icon--sm"></i>
        يوثّق السجل عمليات الموظفين والمشرفين على المنصة منذ تفعيله، ولا يمكن تعديله أو الحذف منه. تظهر بيانات المستفيدين كأسماء حقول فقط دون قيمها.
    </p>

    <section class="sui-card sui-programs-panel">
        <form class="sui-table__filters sui-ops-filters" method="GET" action="{{ route('staff-ui.operations.index') }}">
            <label class="sui-search">
                <i data-lucide="search" class="sui-icon"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="العنصر أو المستفيد" aria-label="بحث بالعنصر أو المستفيد" autocomplete="off">
            </label>
            <x-staff-ui.select name="actor" label="الموظف" :options="['' => 'الكل'] + $actors" :selected="$filters['actor'] ?: ''" />
            <x-staff-ui.select name="action" label="العملية" :options="['' => 'الكل'] + Catalog::ACTIONS" :selected="$filters['action']" />
            <x-staff-ui.select name="section" label="القسم" :options="['' => 'الكل'] + Catalog::SECTIONS" :selected="$filters['section']" />
            <x-staff-ui.date name="from" label="من" :value="$filters['from']?->toDateString()" />
            <x-staff-ui.date name="to" label="إلى" :value="$filters['to']?->toDateString()" />
            <div class="sui-table__filters-actions">
                <x-staff-ui.button size="sm" type="submit">تطبيق</x-staff-ui.button>
                @if ($filtered)
                    <a class="sui-staff-clear" href="{{ route('staff-ui.operations.index') }}">مسح</a>
                @endif
            </div>
            <span class="sui-staff-count sui-ops-count">{{ en_num($operations->total()) }} عملية</span>
        </form>

        @if ($operations->isEmpty())
            <div class="sui-programs-empty">
                <i data-lucide="{{ $filtered ? 'search-x' : 'scroll-text' }}" class="sui-icon"></i>
                <p>{{ $filtered ? 'لا توجد عمليات مطابقة.' : 'لم تُسجَّل أي عملية بعد.' }}</p>
            </div>
        @else
            <div class="sui-table-wrap">
                <table class="sui-table sui-ops-table">
                    <thead>
                        <tr>
                            <th>الوقت</th>
                            <th>الموظف</th>
                            <th>العملية</th>
                            <th>القسم</th>
                            <th>العنصر</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($operations as $operation)
                            @php
                                $typeLabel = Catalog::subjectTypeLabel($operation->subject_type);
                                $target = $operation->targetUser?->name;
                                $routeLabel = $operation->action === 'login' && $operation->route === 'verification.verify' ? 'تأكيد رمز التحقق' : null;
                            @endphp
                            <tr>
                                <td class="sui-reg-table__time">{{ en_digits(ar_date($operation->occurred_at, 'd MMM y، HH:mm:ss')) }}</td>
                                <td>{{ $operation->actor_name ?? '—' }}</td>
                                <td><x-staff-ui.status :tone="$tones[$operation->action] ?? 'muted'">{{ Catalog::ACTIONS[$operation->action] ?? $operation->action }}</x-staff-ui.status></td>
                                <td>{{ Catalog::SECTIONS[$operation->section] ?? $operation->section }}</td>
                                <td>
                                    <details class="sui-ops-details">
                                        <summary>
                                            <span>
                                                {{ collect([in_array($operation->action, ['export', 'request', 'login'], true) ? null : $typeLabel, $operation->subject_label ?? $routeLabel, $target])->filter()->implode(' · ') ?: 'التفاصيل' }}
                                            </span>
                                            <i data-lucide="chevron-down" class="sui-icon sui-icon--sm"></i>
                                        </summary>
                                        @if ($operation->changes)
                                            <ul class="sui-ops-changes">
                                                @foreach ($operation->changes as $change)
                                                    <li>
                                                        <strong>{{ Catalog::FIELDS[$change['field']] ?? $change['field'] }}</strong>
                                                        @if ($change['hidden'] ?? false)
                                                            <span class="sui-ops-muted">تغيّرت القيمة (محجوبة)</span>
                                                        @elseif ($operation->action === 'updated')
                                                            <span><del>{{ $change['old'] ?? 'فارغ' }}</del> ← <ins>{{ $change['new'] ?? 'فارغ' }}</ins></span>
                                                        @else
                                                            <span>{{ $change['new'] ?? $change['old'] }}</span>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                        <dl class="sui-ops-meta" dir="ltr">
                                            @foreach ([
                                                'Record' => $operation->subject_type ? $operation->subject_type.($operation->subject_id ? ' #'.$operation->subject_id : '') : null,
                                                'Route' => trim($operation->method.' '.$operation->route),
                                                'IP' => $operation->ip_address,
                                                'Request' => $operation->request_id,
                                                'Agent' => $operation->user_agent,
                                            ] as $term => $value)
                                                @if (filled($value))
                                                    <div><dt>{{ $term }}</dt><dd>{{ $value }}</dd></div>
                                                @endif
                                            @endforeach
                                        </dl>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('staff-ui.programs.partials.index-pager', ['programs' => $operations])
        @endif
    </section>
</x-staff-ui.layout>
