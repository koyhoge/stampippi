@extends('layouts.app')

@push('head')
<link rel="stylesheet" href="https://unpkg.com/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://unpkg.com/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://unpkg.com/flatpickr@4.6.13/dist/l10n/ja.js"></script>
<style>
    .flatpickr-time {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
    }
    .flatpickr-calendar {
        z-index: 99999 !important;
    }
    /* Hide spin buttons for input fields */
    input.no-spin::-webkit-outer-spin-button,
    input.no-spin::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input.no-spin[type=number] {
        -moz-appearance: textfield;
    }
</style>
@endpush

@section('title', ($isEdit ? $rally->title . ' の管理' : 'スタンプラリー作成') . ' | Stampippi')

@section('content')
<div class="space-y-8">
    <!-- Basic Rally Form -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900">
                    🧭 {{ $isEdit ? 'スタンプラリー設定・ベニュー管理' : '新しいスタンプラリーを作成' }}
                </h1>
                <p class="text-xs text-slate-500 mt-1">
                    開催期間を指定しない「常設ラリー」としても、期間付きのイベントラリーとしても作成できます。
                </p>
            </div>
            @if ($isEdit)
                <a href="{{ route('rallies.show', $rally) }}" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold px-4 py-2 rounded-xl">
                    公開ページ・スタンプ帳を確認する →
                </a>
            @endif
        </div>

        @if (! $isEdit && auth()->user()->maxRalliesAllowed() !== null)
            <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-3.5 text-xs text-indigo-900 flex items-center justify-between gap-2">
                <span>ℹ️ 作成制限: あなたのアカウントはあと <strong>{{ auth()->user()->remainingRalliesCount() }}個</strong> のスタンプラリーを作成できます（上限 {{ auth()->user()->maxRalliesAllowed() }}個）。</span>
            </div>
        @endif

        <form method="POST" action="{{ $isEdit ? route('my.rallies.update', $rally) : route('my.rallies.store') }}" class="space-y-4">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            @php
                $canTransfer = ! $isEdit || auth()->user()->canTransferRallyOwnership($rally);
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">所有オーナー（グループ / 個人）</label>
                    @if ($canTransfer)
                        <select name="group_id" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-indigo-500">
                            <option value="">👤 個人所有 ({{ '@' . ($rally->creator?->handle ?? auth()->user()->handle) }})</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}" @selected(old('group_id', $rally->group_id) == $group->id)>
                                    👥 グループ: {{ $group->name }} ({{ '@' . $group->slug }})
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-500 mt-1">
                            個人所有とあなたの所属グループ間で所有権限を移管できます。
                        </p>
                    @else
                        <input type="hidden" name="group_id" value="{{ $rally->group_id }}">
                        <div class="w-full rounded-xl border border-slate-200 bg-slate-100 px-3.5 py-2 text-sm text-slate-700 flex items-center justify-between">
                            <span>👥 グループ: {{ $rally->group?->name ?? '所属グループ' }}</span>
                            <span class="text-[10px] bg-slate-200 text-slate-600 px-2 py-0.5 rounded font-semibold">変更不可</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">
                            ※ 所有オーナーの変更は作成者本人（{{ '@' . ($rally->creator?->handle ?? '作成者') }}）のみ可能です。
                        </p>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        所属ラリーシリーズ（任意・単発ラリーなら未選択）
                    </label>
                    <select name="rally_series_id" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-indigo-500">
                        <option value="">-- シリーズなし（単発スタンプラリー） --</option>
                        @foreach ($seriesList as $s)
                            <option value="{{ $s->id }}" @selected(old('rally_series_id', $rally->rally_series_id) == $s->id)>
                                📚 {{ $s->title }}{{ $s->group ? ' (' . $s->group->name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">スタンプラリー名</label>
                    <input type="text" name="title" value="{{ old('title', $rally->title) }}" required placeholder="春の街歩きスタンプラリー 2026" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">URLスラッグ (半角英数・ハイフン)</label>
                    <input type="text" name="slug" value="{{ old('slug', $rally->slug) }}" required placeholder="spring-walk-2026" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">説明文</label>
                <textarea name="description" rows="2" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">{{ old('description', $rally->description) }}</textarea>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                    ラリー共通SNSハッシュタグ (任意)
                </label>
                <input type="text" name="hashtag" value="{{ old('hashtag', $rally->hashtag) }}" placeholder="例: #phpcon2026" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono">
                <p class="text-[11px] text-slate-500 mt-1">
                    SNSシェア時の投稿文面に自動で追加されます（#は省略可）。ベニューにもハッシュタグがある場合は両方が付加されます。
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">公開ステータス</label>
                    <select name="visibility" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white">
                        <option value="public" @selected(old('visibility', $rally->visibility) === 'public')>全体公開 (public)</option>
                        <option value="unlisted" @selected(old('visibility', $rally->visibility) === 'unlisted')>限定公開 (unlisted)</option>
                        <option value="draft" @selected(old('visibility', $rally->visibility) === 'draft')>下書き (draft)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">参加者の表示設定</label>
                    <select name="participant_display_mode" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white">
                        <option value="icons" @selected(old('participant_display_mode', $rally->participant_display_mode ?? 'icons') === 'icons')>👥 アイコンと人数を表示</option>
                        <option value="count_only" @selected(old('participant_display_mode', $rally->participant_display_mode ?? 'icons') === 'count_only')>🔢 人数のみ表示</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">コンプリート条件</label>
                    <select name="completion_condition" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white">
                        <option value="all" @selected(old('completion_condition', $rally->completion_condition) === 'all')>全ベニュー制覇で達成</option>
                        <option value="count" @selected(old('completion_condition', $rally->completion_condition) === 'count')>指定数以上の獲得で達成</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">必要獲得数 (指定数達成時のみ)</label>
                    <input type="number" min="1" name="required_locations_count" value="{{ old('required_locations_count', $rally->required_locations_count) }}" placeholder="例: 3" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">開催開始日時（24時間表記・空欄なら常設）</label>
                    <input type="text" name="starts_at" value="{{ old('starts_at', $rally->starts_at?->format('Y-m-d H:i')) }}" placeholder="例: 2026-05-10 09:00" class="flatpickr-datetime w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm bg-white font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">開催終了日時（24時間表記・空欄なら常設）</label>
                    <input type="text" name="ends_at" value="{{ old('ends_at', $rally->ends_at?->format('Y-m-d H:i')) }}" placeholder="例: 2026-05-10 18:00" class="flatpickr-datetime w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm bg-white font-mono">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold px-6 py-2.5 rounded-xl">
                    {{ $isEdit ? '基本設定を保存する' : '作成してベニュー登録へ進む' }}
                </button>
            </div>
        </form>
    </div>

    @if ($isEdit)
        <!-- Registered Venues Section (Directly under Stamp Rally settings) -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <h2 class="text-xl font-extrabold text-slate-900 flex items-center gap-2">
                        <span>📍</span>
                        <span>スタンプロケーション（ベニュー）一覧</span>
                        <span class="text-xs font-bold bg-indigo-50 text-indigo-700 px-2.5 py-0.5 rounded-full">
                            {{ $rally->locations->count() }} 箇所
                        </span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        参加者がチェックインしてスタンプを獲得する各スポットです。
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <button type="button" onclick="openCreateVenueModal()" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-bold px-4 py-2.5 rounded-xl shadow-sm transition">
                        <span>＋</span>
                        <span>新規ベニューを登録</span>
                    </button>
                </div>
            </div>

            <!-- CSV bulk import -->
            <div class="bg-slate-50 rounded-xl border border-slate-200 p-4 sm:p-5 space-y-3">
                <h3 class="text-sm font-bold text-slate-800">📥 CSVからベニューを一括インポート</h3>
                <p class="text-xs text-slate-500 leading-relaxed">
                    1行目に列名を入れたCSVファイルから、ベニューをまとめて登録できます。必須列は
                    <code class="font-mono bg-white px-1 rounded border border-slate-200">name</code>（館名でも可）、
                    <code class="font-mono bg-white px-1 rounded border border-slate-200">latitude</code>（緯度）、
                    <code class="font-mono bg-white px-1 rounded border border-slate-200">longitude</code>（経度）で、
                    任意列として radius_meters（半径）、description（説明）、hashtag、available_from、available_until、stamp_icon_value（プリセット名）、stamp_color、sort_order が使えます。
                    文字コードは UTF-8 / Shift_JIS に対応。同名のベニューが既にある行はスキップされます（最大1000行）。
                    <a href="{{ route('my.rallies.locations.import.template', $rally) }}" class="text-indigo-600 font-semibold hover:underline">サンプルCSVをダウンロード</a>
                </p>

                @if (session('import_errors'))
                    <div class="bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-xl px-4 py-3 space-y-1">
                        <p class="font-bold">スキップされた行があります:</p>
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach (session('import_errors') as $importError)
                                <li>{{ $importError }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('my.rallies.locations.import', $rally) }}" enctype="multipart/form-data" class="flex flex-col lg:flex-row lg:items-end gap-3">
                    @csrf
                    <div class="flex-1">
                        <label for="csv-file" class="block text-xs font-bold text-slate-600 mb-1">CSVファイル <span class="text-rose-500">*</span></label>
                        <input type="file" id="csv-file" name="csv_file" accept=".csv,text/csv,text/plain" required class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer">
                    </div>
                    <div>
                        <label for="csv-default-radius" class="block text-xs font-bold text-slate-600 mb-1">既定の半径 (m)</label>
                        <input type="number" id="csv-default-radius" name="default_radius_meters" value="100" min="10" max="10000" class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="csv-default-color" class="block text-xs font-bold text-slate-600 mb-1">既定のスタンプ色</label>
                        <input type="color" id="csv-default-color" name="default_stamp_color" value="#6366F1" class="w-14 h-9 rounded-lg border border-slate-300 cursor-pointer p-0.5 bg-white">
                    </div>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 bg-slate-800 hover:bg-slate-900 text-white text-xs sm:text-sm font-bold px-4 py-2.5 rounded-xl shadow-sm transition">
                        インポートする
                    </button>
                </form>
            </div>

            @if ($rally->locations->isEmpty())
                <div class="text-center py-10 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                    <p class="text-3xl mb-2">📍</p>
                    <p class="text-sm font-semibold text-slate-700">まだベニューが登録されていません</p>
                    <p class="text-xs text-slate-500 mt-1">「＋ 新規ベニューを登録」ボタンからチェックイン地点を追加しましょう。</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($rally->locations as $loc)
                        <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                            <!-- Venue Summary Row -->
                            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-slate-50/60">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-11 h-11 rounded-xl border-2 flex items-center justify-center shrink-0 bg-white shadow-sm overflow-hidden"
                                         style="border-color: {{ $loc->stamp_color }};">
                                        @if ($loc->hasCustomImage())
                                            <img src="{{ $loc->iconImageUrl() }}" alt="{{ $loc->name }}" class="w-9 h-9 object-contain">
                                        @else
                                            <span class="text-2xl">{{ $loc->iconEmoji() }}</span>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <h3 class="font-bold text-slate-900 text-sm sm:text-base truncate">{{ $loc->name }}</h3>
                                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-slate-200/80 text-slate-700">
                                                半径 {{ $loc->radius_meters }}m
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 mt-1 font-mono">
                                            <span>緯度: {{ number_format($loc->latitude, 6) }}</span>
                                            <span>経度: {{ number_format($loc->longitude, 6) }}</span>
                                            <span class="font-sans text-indigo-600 bg-indigo-50 px-1.5 py-0.2 rounded font-semibold text-[11px]">
                                                期間: {{ $loc->availabilityLabel() }}
                                            </span>
                                            @if ($loc->hashtag)
                                                <span class="font-mono text-indigo-600 bg-indigo-50 border border-indigo-100 px-1.5 py-0.5 rounded font-bold text-[11px]">
                                                    {{ $loc->hashtag }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 self-end sm:self-center shrink-0">
                                    <button type="button"
                                        onclick="openEditVenueModal({{ json_encode([
                                            'id' => $loc->id,
                                            'name' => $loc->name,
                                            'latitude' => (float)$loc->latitude,
                                            'longitude' => (float)$loc->longitude,
                                            'radius_meters' => (int)$loc->radius_meters,
                                            'stamp_color' => $loc->stamp_color,
                                            'stamp_icon_value' => $loc->stamp_icon_value,
                                            'has_custom_image' => $loc->hasCustomImage(),
                                            'available_from' => $loc->available_from?->format('Y-m-d H:i') ?? '',
                                            'available_until' => $loc->available_until?->format('Y-m-d H:i') ?? '',
                                            'description' => $loc->description ?? '',
                                            'hashtag' => $loc->hashtag ?? '',
                                            'update_url' => route('my.rallies.locations.update', [$rally, $loc]),
                                        ]) }})"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition">
                                        <span>✏️</span>
                                        <span>マップで編集</span>
                                    </button>
                                    <form method="POST" action="{{ route('my.rallies.locations.destroy', [$rally, $loc]) }}" onsubmit="return confirm('このベニュー「{{ $loc->name }}」を削除しますか？')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                            <span>🗑️</span>
                                            <span>削除</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Danger Zone: Delete Rally -->
        <div class="bg-white rounded-2xl border border-rose-200 p-6 sm:p-8 space-y-4 shadow-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-rose-600 flex items-center gap-2">
                        <span>⚠️</span>
                        <span>スタンプラリーの削除</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        このスタンプラリーを削除すると、登録されているすべてのベニュー（{{ $rally->locations->count() }}箇所）および参加者のチェックイン履歴（{{ $rally->participations()->count() }}件）が完全に消去されます。この操作は取り消せません。
                    </p>
                </div>
                <button type="button" onclick="openDeleteRallyModal()" class="shrink-0 inline-flex items-center gap-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 hover:border-rose-300 text-xs font-bold px-4 py-2.5 rounded-xl transition">
                    <span>🗑️</span>
                    <span>このラリーを削除する...</span>
                </button>
            </div>
        </div>

        <!-- Delete Rally Confirmation Modal -->
        <div id="delete-rally-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="delete-rally-modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" onclick="closeDeleteRallyModal()"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-2xl transition-all sm:my-8 w-full max-w-lg border border-slate-200">
                    <div class="bg-rose-50 border-b border-rose-100 px-6 py-4 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-2xl">⚠️</span>
                            <h3 class="text-lg font-bold text-rose-900" id="delete-rally-modal-title">
                                スタンプラリーの削除確認
                            </h3>
                        </div>
                        <button type="button" onclick="closeDeleteRallyModal()" class="text-slate-400 hover:text-slate-600 text-2xl font-bold p-1 leading-none">×</button>
                    </div>

                    <div class="p-6 space-y-4">
                        <p class="text-sm text-slate-700 leading-relaxed">
                            本当にスタンプラリー「<strong class="font-bold text-slate-900">{{ $rally->title }}</strong>」を削除しますか？
                        </p>

                        <div class="bg-rose-50/60 border border-rose-200 rounded-xl p-4 text-xs text-rose-800 space-y-2">
                            <p class="font-bold">⚠️ 以下のデータがすべて完全に削除され、復元できません：</p>
                            <ul class="list-disc list-inside space-y-1 text-rose-700">
                                <li>登録されているスタンプロケーション（ベニュー: {{ $rally->locations->count() }}件）</li>
                                <li>参加者のチェックイン履歴および完走証（{{ $rally->participations()->count() }}件）</li>
                                <li>このスタンプラリーの設定情報・公開URL</li>
                            </ul>
                        </div>

                        <div class="pt-2">
                            <label class="flex items-start gap-2.5 cursor-pointer text-xs text-slate-700 select-none">
                                <input type="checkbox" id="confirm-delete-checkbox" onchange="toggleDeleteButton(this.checked)" class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                <span>上記の注意事項を理解し、このスタンプラリーを完全に削除することに同意します</span>
                            </label>
                        </div>
                    </div>

                    <div class="bg-slate-50 border-t border-slate-200 px-6 py-4 flex items-center justify-end gap-3">
                        <button type="button" onclick="closeDeleteRallyModal()" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition">
                            キャンセル
                        </button>
                        <form method="POST" action="{{ route('my.rallies.destroy', $rally) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" id="execute-delete-btn" disabled class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-40 disabled:cursor-not-allowed shadow-sm transition">
                                🗑️ 完全に削除する
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Venue Modal Dialog (Create & Edit with Map Picker) -->
        <div id="venue-modal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="venue-modal-title" role="dialog" aria-modal="true">
            <!-- Modal Backdrop -->
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" onclick="closeVenueModal()"></div>

            <div class="flex min-h-full items-center justify-center p-3 sm:p-4 text-center">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-2xl transition-all sm:my-8 w-full max-w-4xl border border-slate-200">
                    <!-- Modal Header -->
                    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 bg-slate-50">
                        <div>
                            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 flex items-center gap-2" id="venue-modal-title">
                                <span>📍</span>
                                <span id="venue-modal-title-text">新規ベニュー（スタンプロケーション）の追加</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5" id="venue-modal-subtitle">
                                右側の地図をクリックするか住所・施設名で検索して位置を決定してください。
                            </p>
                        </div>
                        <button type="button" onclick="closeVenueModal()" class="rounded-lg p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition">
                            <span class="sr-only">閉じる</span>
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Modal Body (Form) -->
                    <form id="venue-modal-form" method="POST" action="{{ route('my.rallies.locations.store', $rally) }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="_method" id="venue-form-method" value="POST">

                        <div class="p-6 space-y-6 max-h-[calc(85vh-130px)] overflow-y-auto">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <!-- Left Column: Venue Details -->
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            ベニュー名 <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="text" id="venue-name" name="name" required placeholder="例: 正門インフォメーション / 受付ブース" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:ring-2 focus:ring-indigo-500">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            位置情報（緯度 / 経度） <span class="text-rose-500">*</span>
                                        </label>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <span class="text-[10px] text-slate-500">緯度 (Latitude)</span>
                                                <input type="text" inputmode="decimal" id="venue-lat" name="latitude" value="{{ old('latitude', 35.681236) }}" required class="no-spin w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono">
                                            </div>
                                            <div>
                                                <span class="text-[10px] text-slate-500">経度 (Longitude)</span>
                                                <input type="text" inputmode="decimal" id="venue-lng" name="longitude" value="{{ old('longitude', 139.767125) }}" required class="no-spin w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono">
                                            </div>
                                        </div>
                                        <p class="text-[11px] text-slate-500 mt-1">※ 右側の地図をクリックで自動入力されます。Google Map からコピーした座標（15桁や「緯度, 経度」形式）をそのまま貼り付けることも可能です（保存時に小数点以下6桁に丸められます）。</p>
                                    </div>

                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                                チェックイン有効半径 (m) <span class="text-rose-500">*</span>
                                            </label>
                                            <input type="number" id="venue-radius" name="radius_meters" value="{{ old('radius_meters', 100) }}" min="10" max="10000" required class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-sm">
                                            <p class="text-[10px] text-slate-500 mt-0.5">推奨: 屋内・小規模は 50〜100m</p>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                                スタンプ枠カラー <span class="text-rose-500">*</span>
                                            </label>
                                            <div class="flex items-center gap-2">
                                                <input type="color" id="venue-color" name="stamp_color" value="{{ old('stamp_color', '#6366F1') }}" class="w-10 h-10 rounded-xl border border-slate-300 cursor-pointer p-0.5 bg-white">
                                                <span class="text-xs text-slate-500">スタンプ枠とアイコンの色</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            スタンプ絵柄（プリセット絵文字）
                                        </label>
                                        <select id="venue-icon" name="stamp_icon_value" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
                                            <option id="venue-custom-image-option" value="__custom__" class="hidden">🖼️ 現在のカスタム画像を使用中</option>
                                            @foreach ($presetIcons as $key => $icon)
                                                <option value="{{ $key }}" @selected(old('stamp_icon_value', 'star') === $key)>{{ $icon['emoji'] }} {{ $icon['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            <span id="venue-image-label">スタンプ画像 (任意)</span>
                                        </label>
                                        <input type="file" id="venue-image" name="stamp_icon_image" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                        <p class="text-[10px] text-slate-500 mt-1" id="venue-image-help">画像をアップロードすると絵文字の代わりにスタンプ画像が使われます（編集時に変更しない場合は空欄）。</p>
                                    </div>

                                    @if (($reusableStampImages ?? collect())->isNotEmpty())
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                                このラリーで使用中の画像から再利用
                                            </label>
                                            <div class="flex flex-wrap gap-2">
                                                @foreach ($reusableStampImages as $image)
                                                    <button type="button"
                                                        class="venue-reuse-thumb w-14 h-14 rounded-xl border-2 border-slate-200 overflow-hidden bg-white hover:border-indigo-400 transition"
                                                        data-value="{{ $image['value'] }}"
                                                        title="{{ implode('、', $image['names']) }}">
                                                        <img src="{{ $image['url'] }}" alt="{{ $image['names'][0] ?? '' }}" class="w-full h-full object-contain">
                                                    </button>
                                                @endforeach
                                            </div>
                                            <input type="hidden" name="reuse_stamp_image" id="venue-reuse-image" value="">
                                            <p class="text-[10px] text-slate-500 mt-1">クリックで選択（もう一度クリックで解除）。選択した場合は新規アップロード・プリセットより優先されます。画像ファイル自体は共有され、使用中のベニューがなくなるまで削除されません。</p>
                                        </div>
                                    @endif

                                    <div class="border-t border-slate-200 pt-3">
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            限定開放期間 (24時間表記・空欄=ラリー開催期間中常設)
                                        </label>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <span class="text-[10px] text-slate-500">開始日時</span>
                                                <input type="text" id="venue-available-from" name="available_from" value="{{ old('available_from') }}" placeholder="2026-05-10 09:00" class="flatpickr-datetime w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono">
                                            </div>
                                            <div>
                                                <span class="text-[10px] text-slate-500">終了日時</span>
                                                <input type="text" id="venue-available-until" name="available_until" value="{{ old('available_until') }}" placeholder="2026-05-10 18:00" class="flatpickr-datetime w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono">
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            説明・案内 (任意)
                                        </label>
                                        <textarea id="venue-description" name="description" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="ヒントや行き方、開場時間など">{{ old('description') }}</textarea>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">
                                            SNSハッシュタグ (任意)
                                        </label>
                                        <input type="text" id="venue-hashtag" name="hashtag" placeholder="例: #phpcon2026_tokyo" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono">
                                        <p class="text-[10px] text-slate-500 mt-0.5">チェックイン時のSNSシェア文面に自動で追加されます（#は省略可）。ラリー共通タグがある場合は両方が付加されます。</p>
                                    </div>
                                </div>

                                <!-- Right Column: Interactive Map & Search -->
                                <div class="space-y-3">
                                    <div class="space-y-1.5">
                                        <label class="block text-xs font-bold text-slate-700">📍 住所・施設名で検索</label>
                                        <div class="flex gap-2">
                                            <input type="text" id="address-search-input" placeholder="例: 東京駅, 日本武道館, 渋谷区神南..." class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                            <button type="button" id="address-search-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-xl transition shrink-0">
                                                🔍 検索
                                            </button>
                                        </div>
                                        <div id="address-search-results" class="hidden max-h-40 overflow-y-auto rounded-xl border border-slate-200 bg-white text-xs divide-y divide-slate-100 shadow-sm"></div>
                                    </div>

                                    <div>
                                        <div class="flex items-center justify-between text-xs text-slate-600 mb-1">
                                            <span class="font-bold">🗺️ マップからピン指定</span>
                                            <span class="text-[11px] text-slate-400">クリックで位置設定</span>
                                        </div>
                                        <div id="picker-map" class="w-full h-80 sm:h-96 rounded-xl border border-slate-300 shadow-inner"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Footer -->
                        <div class="bg-slate-50 px-6 py-4 flex items-center justify-end gap-3 border-t border-slate-200">
                            <button type="button" onclick="closeVenueModal()" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
                                キャンセル
                            </button>
                            <button type="submit" id="venue-modal-submit-btn" class="rounded-xl bg-indigo-600 px-5 py-2 text-sm font-bold text-white hover:bg-indigo-700 shadow-sm transition">
                                ＋ ベニューを追加
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@if ($isEdit)
@push('scripts')
<script>
    const existingLocations = @json($rally->locations);
    const createVenueStoreUrl = "{{ route('my.rallies.locations.store', $rally) }}";

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    // Modal & Form Elements
    const venueModal = document.getElementById('venue-modal');
    const venueForm = document.getElementById('venue-modal-form');
    const venueFormMethod = document.getElementById('venue-form-method');
    const modalTitleText = document.getElementById('venue-modal-title-text');
    const modalSubtitle = document.getElementById('venue-modal-subtitle');
    const submitBtn = document.getElementById('venue-modal-submit-btn');

    const nameInput = document.getElementById('venue-name');
    const latInput = document.getElementById('venue-lat');
    const lngInput = document.getElementById('venue-lng');
    const radiusInput = document.getElementById('venue-radius');
    const colorInput = document.getElementById('venue-color');
    const iconSelect = document.getElementById('venue-icon');
    const customImageOption = document.getElementById('venue-custom-image-option');
    const imageInput = document.getElementById('venue-image');
    const reuseInput = document.getElementById('venue-reuse-image');
    const reuseThumbs = document.querySelectorAll('.venue-reuse-thumb');
    const descInput = document.getElementById('venue-description');
    const hashtagInput = document.getElementById('venue-hashtag');

    let pickerMap = null;
    let previewMarker = null;
    let previewCircle = null;

    function clearReuseSelection() {
        if (reuseInput) reuseInput.value = '';
        reuseThumbs.forEach(t => {
            t.classList.remove('border-indigo-600', 'ring-2', 'ring-indigo-300');
            t.classList.add('border-slate-200');
        });
    }

    function selectReuseImage(value) {
        if (!reuseInput) return;
        if (reuseInput.value === value) {
            clearReuseSelection();
            return;
        }
        reuseInput.value = value;
        imageInput.value = '';
        reuseThumbs.forEach(t => {
            const on = t.dataset.value === value;
            t.classList.toggle('border-indigo-600', on);
            t.classList.toggle('ring-2', on);
            t.classList.toggle('ring-indigo-300', on);
            t.classList.toggle('border-slate-200', !on);
        });
    }

    reuseThumbs.forEach(t => t.addEventListener('click', () => selectReuseImage(t.dataset.value)));
    imageInput.addEventListener('change', () => { if (imageInput.value) clearReuseSelection(); });
    iconSelect.addEventListener('change', () => clearReuseSelection());

    function setFlatpickrVal(elementId, val) {
        const el = document.getElementById(elementId);
        if (!el) return;
        if (el._flatpickr) {
            el._flatpickr.setDate(val || null, true);
        } else {
            el.value = val || '';
        }
    }

    function syncPreview() {
        if (!pickerMap || !previewMarker || !previewCircle) return;
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);
        const rad = parseInt(radiusInput ? radiusInput.value : 100, 10);
        if (!isNaN(lat) && !isNaN(lng)) {
            previewMarker.setLatLng([lat, lng]);
            previewCircle.setLatLng([lat, lng]);
            previewCircle.setRadius(rad);
        }
    }

    function showModalCommon(targetLat, targetLng) {
        venueModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');

        setTimeout(() => {
            if (!pickerMap) {
                initPickerMap(targetLat, targetLng);
            } else {
                pickerMap.invalidateSize();
                if (!isNaN(targetLat) && !isNaN(targetLng)) {
                    pickerMap.setView([targetLat, targetLng], 15);
                }
                syncPreview();
            }
        }, 150);
    }

    function openCreateVenueModal() {
        if (!venueModal) return;

        venueForm.action = createVenueStoreUrl;
        venueFormMethod.value = 'POST';
        modalTitleText.textContent = '新規ベニュー（スタンプロケーション）の追加';
        modalSubtitle.textContent = '右側の地図をクリックするか住所・施設名で検索して位置を決定してください。';
        submitBtn.textContent = '＋ ベニューを追加';

        nameInput.value = '';
        const lat0 = existingLocations.length > 0 ? parseFloat(existingLocations[0].latitude) : NaN;
        const defaultLat = (!isNaN(lat0) && lat0 >= -90 && lat0 <= 90) ? lat0 : 35.681236;
        const lng0 = existingLocations.length > 0 ? parseFloat(existingLocations[0].longitude) : NaN;
        const defaultLng = (!isNaN(lng0) && lng0 >= -180 && lng0 <= 180) ? lng0 : 139.767125;
        latInput.value = defaultLat.toFixed(6);
        lngInput.value = defaultLng.toFixed(6);
        radiusInput.value = 100;
        colorInput.value = '#6366F1';
        customImageOption.classList.add('hidden');
        iconSelect.value = 'star';
        imageInput.value = '';
        clearReuseSelection();
        setFlatpickrVal('venue-available-from', '');
        setFlatpickrVal('venue-available-until', '');
        descInput.value = '';
        if (hashtagInput) hashtagInput.value = '';

        showModalCommon(defaultLat, defaultLng);
    }

    function openEditVenueModal(loc) {
        if (!venueModal) return;

        venueForm.action = loc.update_url;
        venueFormMethod.value = 'PUT';
        modalTitleText.textContent = `ベニュー「${loc.name}」の編集`;
        modalSubtitle.textContent = '位置情報やスタンプ設定を変更できます。右側の地図をクリックしてピン位置を調整できます。';
        submitBtn.textContent = '変更を保存';

        nameInput.value = loc.name || '';
        const rawLat = parseFloat(loc.latitude);
        const rawLng = parseFloat(loc.longitude);
        const lat = (!isNaN(rawLat) && rawLat >= -90 && rawLat <= 90) ? rawLat : 35.681236;
        const lng = (!isNaN(rawLng) && rawLng >= -180 && rawLng <= 180) ? rawLng : 139.767125;
        latInput.value = lat.toFixed(6);
        lngInput.value = lng.toFixed(6);
        radiusInput.value = loc.radius_meters || 100;
        colorInput.value = loc.stamp_color || '#6366F1';

        if (loc.has_custom_image) {
            customImageOption.classList.remove('hidden');
            iconSelect.value = '__custom__';
        } else {
            customImageOption.classList.add('hidden');
            iconSelect.value = loc.stamp_icon_value || 'star';
        }

        imageInput.value = '';
        clearReuseSelection();
        if (loc.has_custom_image) {
            selectReuseImage(loc.stamp_icon_value);
        }
        setFlatpickrVal('venue-available-from', loc.available_from || '');
        setFlatpickrVal('venue-available-until', loc.available_until || '');
        descInput.value = loc.description || '';
        if (hashtagInput) hashtagInput.value = loc.hashtag || '';

        showModalCommon(lat, lng);
    }

    // Backwards compatibility
    function openVenueModal() {
        openCreateVenueModal();
    }

    function closeVenueModal() {
        if (!venueModal) return;
        venueModal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && venueModal && !venueModal.classList.contains('hidden')) {
            closeVenueModal();
        }
    });

    function initPickerMap(initialLat, initialLng) {
        const pLat = parseFloat(initialLat ?? latInput.value);
        const defaultLat = (!isNaN(pLat) && pLat >= -90 && pLat <= 90) ? pLat : 35.681236;
        const pLng = parseFloat(initialLng ?? lngInput.value);
        const defaultLng = (!isNaN(pLng) && pLng >= -180 && pLng <= 180) ? pLng : 139.767125;

        pickerMap = L.map('picker-map').setView([defaultLat, defaultLng], 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(pickerMap);

        // Render all existing locations in subdued blue
        existingLocations.forEach(loc => {
            const locLat = parseFloat(loc.latitude);
            const locLng = parseFloat(loc.longitude);
            if (!isNaN(locLat) && !isNaN(locLng)) {
                L.marker([locLat, locLng]).addTo(pickerMap).bindPopup(escapeHtml(loc.name));
                L.circle([locLat, locLng], { radius: loc.radius_meters || 100, color: '#6366F1', fillOpacity: 0.12 }).addTo(pickerMap);
            }
        });

        // Current target preview marker and radius in red
        previewMarker = L.marker([defaultLat, defaultLng]).addTo(pickerMap);
        previewCircle = L.circle([defaultLat, defaultLng], {
            radius: parseInt(radiusInput ? radiusInput.value : 100, 10),
            color: '#EF4444',
            fillOpacity: 0.25
        }).addTo(pickerMap);

        function normalizeLatLng(val1, val2) {
            if (isNaN(val1) || isNaN(val2)) return null;
            // Swap if ordered as (lon, lat) where lon > 90 and lat <= 90
            if ((val1 > 90 || val1 < -90) && (val2 >= -90 && val2 <= 90)) {
                return { lat: val2, lng: val1 };
            }
            if (val1 >= -90 && val1 <= 90 && val2 >= -180 && val2 <= 180) {
                return { lat: val1, lng: val2 };
            }
            return null;
        }

        function parseCoordinates(text) {
            if (!text || typeof text !== 'string') return null;
            text = text.trim();

            // 1. Google Maps URL pattern: /@35.681236,139.767125 or ?q=35.681236,139.767125 or ll=35.681236,139.767125
            const urlMatch = text.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/) ||
                             text.match(/[?&](?:q|ll)=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
            if (urlMatch) {
                return normalizeLatLng(parseFloat(urlMatch[1]), parseFloat(urlMatch[2]));
            }

            // 2. Direct coordinate pairs: "lat, lng" or "lat、lng" or "lat lng" (brackets stripped)
            const cleaned = text.replace(/^[(\[]|[)\]]$/g, '').trim();
            const parts = cleaned.split(/[,、\s\t]+/).filter(Boolean);
            if (parts.length >= 2) {
                const p0 = parseFloat(parts[0]);
                const p1 = parseFloat(parts[1]);
                if (!isNaN(p0) && !isNaN(p1)) {
                    return normalizeLatLng(p0, p1);
                }
            }
            return null;
        }

        function applyLocationResult(lat, lng, label) {
            const numLat = parseFloat(lat);
            const numLng = parseFloat(lng);
            if (isNaN(numLat) || isNaN(numLng) || numLat < -90 || numLat > 90 || numLng < -180 || numLng > 180) {
                console.warn('Invalid coordinates in applyLocationResult:', lat, lng);
                return;
            }
            latInput.value = numLat.toFixed(6);
            lngInput.value = numLng.toFixed(6);
            syncPreview();
            if (pickerMap) {
                pickerMap.setView([numLat, numLng], 16);
            }
            if (previewMarker && label) {
                previewMarker.bindPopup(escapeHtml(label)).openPopup();
            }
        }

        pickerMap.on('click', function (e) {
            applyLocationResult(e.latlng.lat, e.latlng.lng, 'マップクリック位置');
        });

        latInput.addEventListener('input', syncPreview);
        lngInput.addEventListener('input', syncPreview);
        if (radiusInput) radiusInput.addEventListener('input', syncPreview);

        // Allow pasting coordinates or Google Maps URLs into either coordinate field or search box
        function handleCoordinatePaste(e) {
            const text = (e.clipboardData || window.clipboardData)?.getData('text');
            const coords = parseCoordinates(text);
            if (coords) {
                e.preventDefault();
                applyLocationResult(coords.lat, coords.lng, `指定座標 (${coords.lat.toFixed(6)}, ${coords.lng.toFixed(6)})`);
            }
        }
        latInput.addEventListener('paste', handleCoordinatePaste);
        lngInput.addEventListener('paste', handleCoordinatePaste);

        function handleCoordinateChange(e) {
            const coords = parseCoordinates(e.target.value);
            if (coords) {
                applyLocationResult(coords.lat, coords.lng, `指定座標 (${coords.lat.toFixed(6)}, ${coords.lng.toFixed(6)})`);
            }
        }
        latInput.addEventListener('change', handleCoordinateChange);
        lngInput.addEventListener('change', handleCoordinateChange);

        // Address / Place Search
        const searchInput = document.getElementById('address-search-input');
        const searchBtn = document.getElementById('address-search-btn');
        const searchResults = document.getElementById('address-search-results');

        if (searchInput) searchInput.addEventListener('paste', handleCoordinatePaste);

        async function searchAddress() {
            const query = searchInput.value.trim();
            if (!query) return;

            // Direct coordinate check first
            const directCoords = parseCoordinates(query);
            if (directCoords) {
                applyLocationResult(directCoords.lat, directCoords.lng, `指定座標 (${directCoords.lat.toFixed(6)}, ${directCoords.lng.toFixed(6)})`);
                searchResults.classList.remove('hidden');
                searchResults.innerHTML = `<div class="p-2.5 text-emerald-700 font-semibold bg-emerald-50 rounded-lg">📍 座標を適用しました (${directCoords.lat.toFixed(6)}, ${directCoords.lng.toFixed(6)})</div>`;
                return;
            }

            searchBtn.disabled = true;
            searchBtn.innerHTML = '<svg class="animate-spin -ml-0.5 mr-1.5 h-3.5 w-3.5 text-white inline-block shrink-0 align-middle" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>検索中...';
            searchResults.classList.remove('hidden');
            searchResults.innerHTML = '<div class="p-2.5 text-slate-500">検索しています...</div>';

            try {
                let items = [];

                // 1. Backend geocoding proxy (with User-Agent & server cache)
                try {
                    const geocodeUrl = `{{ route('my.rallies.geocode') }}?q=${encodeURIComponent(query)}`;
                    const res = await fetch(geocodeUrl, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        items = await res.json();
                    }
                } catch (beErr) {
                    console.warn('Backend geocode failed, trying client-side GSI fallback:', beErr);
                }

                // 2. Client-side GSI fallback if backend proxy returned empty or failed
                if (!Array.isArray(items) || items.length === 0) {
                    try {
                        const gsiUrl = `https://msearch.gsi.go.jp/address-search/AddressSearch?q=${encodeURIComponent(query)}`;
                        const gsiRes = await fetch(gsiUrl);
                        if (gsiRes.ok) {
                            const gsiItems = await gsiRes.json();
                            if (Array.isArray(gsiItems)) {
                                items = gsiItems.slice(0, 5).map(g => {
                                    const coords = g?.geometry?.coordinates;
                                    if (Array.isArray(coords) && coords.length >= 2) {
                                        const lon = parseFloat(coords[0]);
                                        const lat = parseFloat(coords[1]);
                                        if (!isNaN(lat) && !isNaN(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180) {
                                            return {
                                                lat: lat,
                                                lng: lon,
                                                display_name: g?.properties?.title || `${lat}, ${lon}`
                                            };
                                        }
                                    }
                                    return null;
                                }).filter(Boolean);
                            }
                        }
                    } catch (gsiErr) {
                        console.warn('GSI fallback failed:', gsiErr);
                    }
                }

                if (!Array.isArray(items) || items.length === 0) {
                    searchResults.innerHTML = '<div class="p-2.5 text-rose-600">該当する場所が見つかりませんでした。別のキーワードや市区町村名でお試しください。</div>';
                    return;
                }

                searchResults.innerHTML = '';
                items.forEach((item, idx) => {
                    const lat = parseFloat(item.lat);
                    const lng = parseFloat(item.lng || item.lon);
                    if (isNaN(lat) || isNaN(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) return;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full text-left px-3 py-2 hover:bg-indigo-50 transition flex items-center justify-between gap-2';
                    btn.innerHTML = `<span class="truncate text-slate-800">📍 ${escapeHtml(item.display_name)}</span><span class="text-[10px] text-indigo-600 font-bold shrink-0">選択</span>`;
                    btn.addEventListener('click', () => {
                        applyLocationResult(lat, lng, item.display_name);
                    });
                    searchResults.appendChild(btn);

                    if (idx === 0) {
                        applyLocationResult(lat, lng, item.display_name);
                    }
                });
            } catch (err) {
                searchResults.innerHTML = '<div class="p-2.5 text-rose-600">検索中にエラーが発生しました。</div>';
            } finally {
                searchBtn.disabled = false;
                searchBtn.innerHTML = '🔍 検索';
            }
        }

        if (searchBtn && searchInput) {
            searchBtn.addEventListener('click', searchAddress);
            searchInput.addEventListener('keydown', function (e) {
                if (e.isComposing) return;
                if (e.key === 'Enter') {
                    e.preventDefault();
                    searchAddress();
                }
            });
        }

        // Validate coordinates before submitting venue form
        if (venueForm) {
            venueForm.addEventListener('submit', function (e) {
                const lat = parseFloat(latInput.value);
                const lng = parseFloat(lngInput.value);
                if (isNaN(lat) || latInput.value.trim() === '' || lat < -90 || lat > 90) {
                    e.preventDefault();
                    alert('有効な緯度（-90〜90の数値）を入力してください。地図をクリックするか住所・施設名で検索して位置を設定できます。');
                    latInput.focus();
                    return false;
                }
                if (isNaN(lng) || lngInput.value.trim() === '' || lng < -180 || lng > 180) {
                    e.preventDefault();
                    alert('有効な経度（-180〜180の数値）を入力してください。地図をクリックするか住所・施設名で検索して位置を設定できます。');
                    lngInput.focus();
                    return false;
                }
            });
        }
    }

    function openDeleteRallyModal() {
        const modal = document.getElementById('delete-rally-modal');
        const chk = document.getElementById('confirm-delete-checkbox');
        const btn = document.getElementById('execute-delete-btn');
        if (chk) chk.checked = false;
        if (btn) btn.disabled = true;
        if (modal) {
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }
    }

    function closeDeleteRallyModal() {
        const modal = document.getElementById('delete-rally-modal');
        if (modal) {
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
    }

    function toggleDeleteButton(checked) {
        const btn = document.getElementById('execute-delete-btn');
        if (btn) {
            btn.disabled = !checked;
        }
    }
</script>
@endpush
@endif

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof flatpickr !== 'undefined') {
            flatpickr('.flatpickr-datetime', {
                enableTime: true,
                time_24hr: true,
                dateFormat: 'Y-m-d H:i',
                locale: 'ja',
                allowInput: true,
                disableMobile: true,
            });
        }
    });
</script>
@endpush

