<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\RallySeries;
use App\Models\StampLocation;
use App\Models\StampRally;
use App\Services\StampStorage\StampImageStorageManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RallyManageController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();
        $max = $user->maxRalliesAllowed();
        $limitMessage = $max !== null
            ? "スタンプラリーの作成上限数（{$max}件）に達しているため、これ以上新規作成できません。"
            : 'スタンプラリーの新規作成権限がありません。';
        abort_unless($user->canCreateRally(), 403, $limitMessage);

        if ($user->isAdmin()) {
            $groups = Group::orderBy('name')->get();
            $seriesList = RallySeries::with('group')->orderBy('title')->get();
        } else {
            $groups = $user->groups()->orderBy('name')->get();
            $groupIds = $groups->pluck('id');
            $seriesList = RallySeries::with('group')
                ->whereIn('group_id', $groupIds)
                ->orderBy('title')
                ->get();
        }

        $defaultSeriesId = $request->query('series_id') ?: null;
        $defaultGroupId = $request->query('group_id');
        if (! $defaultGroupId && $defaultSeriesId) {
            $defaultGroupId = $seriesList->firstWhere('id', (int) $defaultSeriesId)?->group_id;
        }

        $rally = new StampRally([
            'visibility' => 'public',
            'participant_display_mode' => 'icons',
            'completion_condition' => 'all',
            'rally_series_id' => $defaultSeriesId,
            'group_id' => $defaultGroupId,
        ]);

        return view('manage.rallies.form', [
            'rally' => $rally,
            'groups' => $groups,
            'seriesList' => $seriesList,
            'presetIcons' => StampLocation::presetIcons(),
            'copyableLocations' => collect(),
            'reusableStampImages' => collect(),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $max = $user->maxRalliesAllowed();
        $limitMessage = $max !== null
            ? "スタンプラリーの作成上限数（{$max}件）に達しているため、これ以上新規作成できません。"
            : 'スタンプラリーの新規作成権限がありません。';
        abort_unless($user->canCreateRally(), 403, $limitMessage);

        $groupIds = $user->isAdmin()
            ? Group::pluck('id')->all()
            : $user->groups()->pluck('groups.id')->all();

        $seriesRule = ['nullable', 'exists:rally_series,id'];

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:stamp_rallies,slug'],
            'group_id' => ['nullable', Rule::in($groupIds)],
            'rally_series_id' => $seriesRule,
            'description' => ['nullable', 'string', 'max:3000'],
            'hashtag' => ['nullable', 'string', 'max:100'],
            'visibility' => ['required', Rule::in(['draft', 'public', 'unlisted'])],
            'participant_display_mode' => ['nullable', Rule::in(['icons', 'count_only'])],
            'completion_condition' => ['required', Rule::in(['all', 'count'])],
            'required_locations_count' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $series = null;
        if (! empty($validated['rally_series_id'])) {
            $series = RallySeries::findOrFail($validated['rally_series_id']);
            abort_unless($user->canManageSeries($series), 403, '選択されたラリーシリーズにスタンプラリーを追加する権限がありません。');
        }

        $resolvedGroupId = ($series && $series->group_id && ! $user->isAdmin())
            ? $series->group_id
            : (($validated['group_id'] ?? null) ?: $series?->group_id);

        $rally = StampRally::create([
            'creator_id' => $user->id,
            'group_id' => $resolvedGroupId,
            'rally_series_id' => ($validated['rally_series_id'] ?? null) ?: null,
            'slug' => strtolower($validated['slug']),
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'hashtag' => ($validated['hashtag'] ?? null) ?: null,
            'visibility' => $validated['visibility'],
            'participant_display_mode' => $validated['participant_display_mode'] ?? 'icons',
            'completion_condition' => $validated['completion_condition'],
            'required_locations_count' => $validated['completion_condition'] === 'count'
                ? ($validated['required_locations_count'] ?? 1)
                : null,
            'starts_at' => ($validated['starts_at'] ?? null) ?: null,
            'ends_at' => ($validated['ends_at'] ?? null) ?: null,
        ]);

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', "スタンプラリー「{$rally->title}」を作成しました！続けて地図からスタンプロケーション（ベニュー）を追加しましょう。");
    }

    public function edit(Request $request, StampRally $rally): View
    {
        $user = $request->user();
        abort_unless($user->canManageRally($rally), 403, 'このスタンプラリーを編集する権限がありません。');

        $rally->load(['locations', 'series', 'group']);

        if ($user->isAdmin()) {
            $groups = Group::orderBy('name')->get();
            $seriesList = RallySeries::with('group')->orderBy('title')->get();
            $manageableRallyIds = StampRally::where('id', '!=', $rally->id)->pluck('id');
        } else {
            $groups = $user->groups()->orderBy('name')->get();
            $groupIds = $groups->pluck('id');
            $seriesList = RallySeries::with('group')
                ->whereIn('group_id', $groupIds)
                ->orderBy('title')
                ->get();

            $manageableRallyIds = StampRally::where('id', '!=', $rally->id)
                ->where(function ($q) use ($user, $groupIds) {
                    $q->where('creator_id', $user->id);
                    if ($groupIds->isNotEmpty()) {
                        $q->orWhereIn('group_id', $groupIds)
                            ->orWhereHas('series', fn ($sq) => $sq->whereIn('group_id', $groupIds));
                    }
                })
                ->pluck('id');
        }

        $copyableLocations = StampLocation::with('rally')
            ->whereIn('stamp_rally_id', $manageableRallyIds)
            ->orderBy('name')
            ->get();

        $reusableStampImages = $rally->locations
            ->filter(fn (StampLocation $loc) => $loc->hasCustomImage())
            ->groupBy('stamp_icon_value')
            ->map(fn ($group) => [
                'value' => $group->first()->stamp_icon_value,
                'url' => $group->first()->iconImageUrl(),
                'names' => $group->pluck('name')->all(),
            ])
            ->values();

        return view('manage.rallies.form', [
            'rally' => $rally,
            'groups' => $groups,
            'seriesList' => $seriesList,
            'presetIcons' => StampLocation::presetIcons(),
            'copyableLocations' => $copyableLocations,
            'reusableStampImages' => $reusableStampImages,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, StampRally $rally): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageRally($rally), 403, 'このスタンプラリーを更新する権限がありません。');

        $groupIds = $user->isAdmin()
            ? Group::pluck('id')->all()
            : $user->groups()->pluck('groups.id')->all();

        $seriesRule = ['nullable', 'exists:rally_series,id'];

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9_-]+$/',
                Rule::unique('stamp_rallies', 'slug')->ignore($rally->id),
            ],
            'group_id' => ['nullable', Rule::in($groupIds)],
            'rally_series_id' => $seriesRule,
            'description' => ['nullable', 'string', 'max:3000'],
            'hashtag' => ['nullable', 'string', 'max:100'],
            'visibility' => ['required', Rule::in(['draft', 'public', 'unlisted'])],
            'participant_display_mode' => ['nullable', Rule::in(['icons', 'count_only'])],
            'completion_condition' => ['required', Rule::in(['all', 'count'])],
            'required_locations_count' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $series = null;
        if (! empty($validated['rally_series_id'])) {
            $series = RallySeries::findOrFail($validated['rally_series_id']);
            abort_unless($user->canManageSeries($series), 403, '選択されたラリーシリーズにスタンプラリーを追加する権限がありません。');
        }

        $resolvedGroupId = ($series && $series->group_id && ! $user->isAdmin())
            ? $series->group_id
            : (($validated['group_id'] ?? null) ?: $series?->group_id);

        // Pattern B: Only the creator (or admin) can transfer ownership between personal and groups
        if ((int) ($resolvedGroupId ?? 0) !== (int) ($rally->group_id ?? 0)) {
            abort_unless($user->canTransferRallyOwnership($rally), 403, 'スタンプラリーの所有オーナー（グループ / 個人）の変更は作成者本人のみ可能です。');
        }

        $rally->update([
            'group_id' => $resolvedGroupId,
            'rally_series_id' => ($validated['rally_series_id'] ?? null) ?: null,
            'slug' => strtolower($validated['slug']),
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'hashtag' => ($validated['hashtag'] ?? null) ?: null,
            'visibility' => $validated['visibility'],
            'participant_display_mode' => $validated['participant_display_mode'] ?? 'icons',
            'completion_condition' => $validated['completion_condition'],
            'required_locations_count' => $validated['completion_condition'] === 'count'
                ? ($validated['required_locations_count'] ?? 1)
                : null,
            'starts_at' => ($validated['starts_at'] ?? null) ?: null,
            'ends_at' => ($validated['ends_at'] ?? null) ?: null,
        ]);

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', 'スタンプラリー基本情報を更新しました。');
    }

    public function destroy(
        Request $request,
        StampRally $rally,
        StampImageStorageManager $stampStorage
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user->canManageRally($rally), 403, 'このスタンプラリーを削除する権限がありません。');

        $title = $rally->title;

        // Clean up custom stamp images associated with locations if not used elsewhere
        $locations = $rally->locations()->get();
        foreach ($locations as $location) {
            if (
                $location->hasCustomImage()
                && ! StampLocation::where('id', '!=', $location->id)->where('stamp_icon_value', $location->stamp_icon_value)->exists()
            ) {
                $stampStorage->delete($location->stamp_icon_value);
            }
        }

        $rally->delete();

        return redirect()->route('my.index')
            ->with('status', "スタンプラリー「{$title}」を削除しました。");
    }

    public function storeLocation(
        Request $request,
        StampRally $rally,
        StampImageStorageManager $stampStorage
    ): RedirectResponse {
        abort_unless($request->user()->canManageRally($rally), 403, 'このスタンプラリーにベニューを追加する権限がありません。');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'hashtag' => ['nullable', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:10000'],
            'available_from' => ['nullable', 'date'],
            'available_until' => ['nullable', 'date', 'after_or_equal:available_from'],
            'stamp_icon_value' => ['nullable', Rule::in(array_keys(StampLocation::presetIcons()))],
            'stamp_icon_image' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,gif,svg', 'max:2048'],
            'reuse_stamp_image' => ['nullable', 'string', Rule::exists('stamp_locations', 'stamp_icon_value')->where(fn ($q) => $q->where('stamp_rally_id', $rally->id)->where('stamp_icon_type', 'custom'))],
            'stamp_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $nextOrder = $validated['sort_order'] ?? (($rally->locations()->max('sort_order') ?? 0) + 1);

        if ($request->hasFile('stamp_icon_image')) {
            $iconType = 'custom';
            $iconValue = $stampStorage->store($request->file('stamp_icon_image'));
        } elseif (! empty($validated['reuse_stamp_image'])) {
            $iconType = 'custom';
            $iconValue = $validated['reuse_stamp_image'];
        } else {
            $iconType = 'preset';
            $iconValue = $validated['stamp_icon_value'] ?? 'star';
        }

        $rally->locations()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'hashtag' => ($validated['hashtag'] ?? null) ?: null,
            'latitude' => round((float) $validated['latitude'], 6),
            'longitude' => round((float) $validated['longitude'], 6),
            'radius_meters' => $validated['radius_meters'],
            'available_from' => ($validated['available_from'] ?? null) ?: null,
            'available_until' => ($validated['available_until'] ?? null) ?: null,
            'stamp_icon_type' => $iconType,
            'stamp_icon_value' => $iconValue,
            'stamp_color' => $validated['stamp_color'],
            'sort_order' => $nextOrder,
        ]);

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', "スタンプロケーション（ベニュー）「{$validated['name']}」を追加しました！");
    }

    public function importLocations(Request $request, StampRally $rally): RedirectResponse
    {
        abort_unless($request->user()->canManageRally($rally), 403, 'このスタンプラリーにベニューをインポートする権限がありません。');

        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'max:5120'],
            'default_radius_meters' => ['nullable', 'integer', 'min:10', 'max:10000'],
            'default_stamp_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $defaultRadius = $validated['default_radius_meters'] ?? 100;
        $defaultColor = $validated['default_stamp_color'] ?? '#6366F1';

        $contents = file_get_contents($request->file('csv_file')->getRealPath());
        if ($contents === false) {
            return redirect()->route('my.rallies.edit', $rally)
                ->withErrors(['csv_file' => 'CSVファイルを読み取れませんでした。']);
        }

        // Accept UTF-8 (with or without BOM) and Shift_JIS, the default encoding
        // of CSV files saved by Excel in Japanese environments.
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'SJIS-win');
        }
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        // Map accepted header labels (English or Japanese) to field names.
        $aliases = [
            'name' => 'name', '館名' => 'name', '名称' => 'name', 'ベニュー名' => 'name',
            'latitude' => 'latitude', '緯度' => 'latitude',
            'longitude' => 'longitude', '経度' => 'longitude',
            'radius_meters' => 'radius_meters', '半径' => 'radius_meters', '半径(m)' => 'radius_meters', '半径（m）' => 'radius_meters',
            'description' => 'description', '説明' => 'description',
            'hashtag' => 'hashtag', 'ハッシュタグ' => 'hashtag',
            'available_from' => 'available_from', '開始日時' => 'available_from',
            'available_until' => 'available_until', '終了日時' => 'available_until',
            'stamp_icon_value' => 'stamp_icon_value', 'アイコン' => 'stamp_icon_value',
            'stamp_color' => 'stamp_color', '色' => 'stamp_color',
            'sort_order' => 'sort_order', '並び順' => 'sort_order',
        ];

        $header = fgetcsv($stream);
        if ($header === false) {
            fclose($stream);

            return redirect()->route('my.rallies.edit', $rally)
                ->withErrors(['csv_file' => 'CSVファイルが空です。']);
        }

        $columns = [];
        foreach ($header as $index => $label) {
            $label = trim((string) $label);
            $key = $aliases[$label] ?? $aliases[mb_strtolower($label)] ?? null;
            if ($key !== null) {
                $columns[$index] = $key;
            }
        }

        foreach (['name' => 'name（館名）', 'latitude' => 'latitude（緯度）', 'longitude' => 'longitude（経度）'] as $required => $label) {
            if (! in_array($required, $columns, true)) {
                fclose($stream);

                return redirect()->route('my.rallies.edit', $rally)
                    ->withErrors(['csv_file' => "CSVに必須列「{$label}」がありません。1行目に列名を入れてください。"]);
            }
        }

        $presetKeys = array_keys(StampLocation::presetIcons());
        $seenNames = $rally->locations()->pluck('name')->map(fn ($n) => trim($n))->all();
        $nextOrder = ($rally->locations()->max('sort_order') ?? 0) + 1;

        $toCreate = [];
        $errors = [];
        $lineNo = 1;

        while (($row = fgetcsv($stream)) !== false) {
            $lineNo++;

            // Skip completely empty lines.
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if (count($toCreate) + count($errors) >= 1000) {
                $errors[] = 'データ行が上限の1000行を超えたため、残りの行は読み込まれませんでした。';
                break;
            }

            $data = [];
            foreach ($columns as $index => $key) {
                $value = isset($row[$index]) ? trim((string) $row[$index]) : null;
                $data[$key] = ($value === '') ? null : $value;
            }

            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'max:120'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'radius_meters' => ['nullable', 'integer', 'min:10', 'max:10000'],
                'description' => ['nullable', 'string', 'max:1000'],
                'hashtag' => ['nullable', 'string', 'max:100'],
                'available_from' => ['nullable', 'date'],
                'available_until' => ['nullable', 'date', 'after_or_equal:available_from'],
                'stamp_icon_value' => ['nullable', Rule::in($presetKeys)],
                'stamp_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'sort_order' => ['nullable', 'integer'],
            ]);

            if ($validator->fails()) {
                $errors[] = "{$lineNo}行目: " . implode(' ', $validator->errors()->all());
                continue;
            }

            $v = $validator->validated();

            // Skip venues whose name already exists in this rally (or earlier in the CSV).
            if (in_array($v['name'], $seenNames, true)) {
                $errors[] = "{$lineNo}行目: 同名のベニュー「{$v['name']}」が既にあるためスキップしました。";
                continue;
            }
            $seenNames[] = $v['name'];

            $toCreate[] = [
                'name' => $v['name'],
                'description' => $v['description'] ?? null,
                'hashtag' => ($v['hashtag'] ?? null) ?: null,
                'latitude' => round((float) $v['latitude'], 6),
                'longitude' => round((float) $v['longitude'], 6),
                'radius_meters' => $v['radius_meters'] ?? $defaultRadius,
                'available_from' => ($v['available_from'] ?? null) ?: null,
                'available_until' => ($v['available_until'] ?? null) ?: null,
                'stamp_icon_type' => 'preset',
                'stamp_icon_value' => $v['stamp_icon_value'] ?? 'star',
                'stamp_color' => $v['stamp_color'] ?? $defaultColor,
                'sort_order' => $v['sort_order'] ?? $nextOrder++,
            ];
            if (isset($v['sort_order'])) {
                $nextOrder = max($nextOrder, (int) $v['sort_order'] + 1);
            }
        }
        fclose($stream);

        DB::transaction(function () use ($rally, $toCreate) {
            foreach ($toCreate as $attributes) {
                $rally->locations()->create($attributes);
            }
        });

        $status = count($toCreate) . '件のベニューをインポートしました。';
        if ($errors !== []) {
            $status .= ' ' . count($errors) . '件の行をスキップしました。';
        }

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', $status)
            ->with('import_errors', $errors);
    }

    public function downloadImportTemplate(Request $request, StampRally $rally): StreamedResponse
    {
        abort_unless($request->user()->canManageRally($rally), 403, 'このスタンプラリーを編集する権限がありません。');

        $csv = implode("\n", [
            'name,latitude,longitude,radius_meters,description,hashtag,available_from,available_until,stamp_icon_value,stamp_color,sort_order',
            'サンプル会場A,35.681236,139.767125,100,駅前の広場です,#sample,,,star,#6366F1,1',
            'サンプル会場B,35.689500,139.691700,150,,,,,conference,#E11D48,2',
            '',
        ]);

        return response()->streamDownload(function () use ($csv) {
            // Prepend a UTF-8 BOM so Excel opens the file without garbling Japanese text.
            echo "\xEF\xBB\xBF" . $csv;
        }, 'venue-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updateLocation(
        Request $request,
        StampRally $rally,
        StampLocation $location,
        StampImageStorageManager $stampStorage
    ): RedirectResponse {
        abort_unless($request->user()->canManageRally($rally), 403, 'このベニューを更新する権限がありません。');
        abort_unless((int) $location->stamp_rally_id === (int) $rally->id, 404, '指定されたベニューはこのスタンプラリーに存在しません。');

        $allowedIconValues = array_merge(array_keys(StampLocation::presetIcons()), ['__custom__']);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'hashtag' => ['nullable', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:10000'],
            'available_from' => ['nullable', 'date'],
            'available_until' => ['nullable', 'date', 'after_or_equal:available_from'],
            'stamp_icon_value' => ['required', Rule::in($allowedIconValues)],
            'stamp_icon_image' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,gif,svg', 'max:2048'],
            'reuse_stamp_image' => ['nullable', 'string', Rule::exists('stamp_locations', 'stamp_icon_value')->where(fn ($q) => $q->where('stamp_rally_id', $rally->id)->where('stamp_icon_type', 'custom'))],
            'stamp_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $iconType = $location->stamp_icon_type;
        $iconValue = $location->stamp_icon_value;

        if ($request->hasFile('stamp_icon_image')) {
            if (
                $location->hasCustomImage()
                && ! StampLocation::where('id', '!=', $location->id)->where('stamp_icon_value', $location->stamp_icon_value)->exists()
            ) {
                $stampStorage->delete($location->stamp_icon_value);
            }
            $iconType = 'custom';
            $iconValue = $stampStorage->store($request->file('stamp_icon_image'));
        } elseif (! empty($validated['reuse_stamp_image'])) {
            if (! ($location->stamp_icon_type === 'custom' && $location->stamp_icon_value === $validated['reuse_stamp_image'])) {
                if (
                    $location->hasCustomImage()
                    && ! StampLocation::where('id', '!=', $location->id)->where('stamp_icon_value', $location->stamp_icon_value)->exists()
                ) {
                    $stampStorage->delete($location->stamp_icon_value);
                }
                $iconType = 'custom';
                $iconValue = $validated['reuse_stamp_image'];
            }
        } elseif ($validated['stamp_icon_value'] !== '__custom__') {
            if (
                $location->hasCustomImage()
                && ! StampLocation::where('id', '!=', $location->id)->where('stamp_icon_value', $location->stamp_icon_value)->exists()
            ) {
                $stampStorage->delete($location->stamp_icon_value);
            }
            $iconType = 'preset';
            $iconValue = $validated['stamp_icon_value'];
        }

        $location->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'hashtag' => ($validated['hashtag'] ?? null) ?: null,
            'latitude' => round((float) $validated['latitude'], 6),
            'longitude' => round((float) $validated['longitude'], 6),
            'radius_meters' => $validated['radius_meters'],
            'available_from' => ($validated['available_from'] ?? null) ?: null,
            'available_until' => ($validated['available_until'] ?? null) ?: null,
            'stamp_icon_type' => $iconType,
            'stamp_icon_value' => $iconValue,
            'stamp_color' => $validated['stamp_color'],
            'sort_order' => $validated['sort_order'] ?? $location->sort_order,
        ]);

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', "ロケーション「{$location->name}」を更新しました。");
    }

    public function destroyLocation(
        Request $request,
        StampRally $rally,
        StampLocation $location,
        StampImageStorageManager $stampStorage
    ): RedirectResponse {
        abort_unless($request->user()->canManageRally($rally), 403, 'このベニューを削除する権限がありません。');
        abort_unless((int) $location->stamp_rally_id === (int) $rally->id, 404, '指定されたベニューはこのスタンプラリーに存在しません。');

        if (
            $location->hasCustomImage()
            && ! StampLocation::where('id', '!=', $location->id)->where('stamp_icon_value', $location->stamp_icon_value)->exists()
        ) {
            $stampStorage->delete($location->stamp_icon_value);
        }

        $name = $location->name;
        $location->delete();

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', "ロケーション「{$name}」を削除しました。");
    }

    public function copyLocation(Request $request, StampRally $rally): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageRally($rally), 403, 'このスタンプラリーにベニューを追加する権限がありません。');

        $validated = $request->validate([
            'source_location_id' => ['required', 'exists:stamp_locations,id'],
        ]);

        $source = StampLocation::with('rally')->findOrFail($validated['source_location_id']);
        abort_unless($user->canManageRally($source->rally), 403, 'コピー元のベニューを参照する権限がありません。');

        $nextOrder = ($rally->locations()->max('sort_order') ?? 0) + 1;

        $rally->locations()->create([
            'name' => $source->name,
            'description' => $source->description,
            'hashtag' => $source->hashtag,
            'latitude' => $source->latitude,
            'longitude' => $source->longitude,
            'radius_meters' => $source->radius_meters,
            'available_from' => null,
            'available_until' => null,
            'stamp_icon_type' => $source->stamp_icon_type,
            'stamp_icon_value' => $source->stamp_icon_value,
            'stamp_color' => $source->stamp_color,
            'sort_order' => $nextOrder,
        ]);

        return redirect()->route('my.rallies.edit', $rally)
            ->with('status', "過去ロケーション「{$source->name}」からベニュー情報をコピーして追加しました！");
    }

    public function geocode(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q', ''));
        if ($query === '') {
            return response()->json([]);
        }

        // Direct coordinate check (lat, lng or Google Maps @lat,lng format)
        if (preg_match('/@?(-?\d+(?:\.\d+)?)[,\s、\t]+(-?\d+(?:\.\d+)?)/u', $query, $matches)) {
            $val1 = (float) $matches[1];
            $val2 = (float) $matches[2];

            if (($val1 > 90 || $val1 < -90) && ($val2 >= -90 && $val2 <= 90)) {
                $lat = $val2;
                $lng = $val1;
            } elseif ($val1 >= -90 && $val1 <= 90 && ($val2 >= -180 && $val2 <= 180)) {
                $lat = $val1;
                $lng = $val2;
            } else {
                $lat = null;
                $lng = null;
            }

            if ($lat !== null && $lng !== null) {
                return response()->json([
                    [
                        'lat' => round($lat, 6),
                        'lng' => round($lng, 6),
                        'display_name' => "指定座標: {$lat}, {$lng}",
                    ],
                ]);
            }
        }

        $cacheKey = 'geocode:' . md5($query);
        $results = Cache::remember($cacheKey, 86400, function () use ($query) {
            $items = [];

            // 1. Try Nominatim with appropriate User-Agent
            try {
                $osmUrl = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
                    'format' => 'json',
                    'accept-language' => 'ja',
                    'limit' => 5,
                    'q' => $query,
                ]);

                $response = Http::withHeaders([
                    'User-Agent' => 'Stampippi/1.0 (' . config('app.url', 'https://stampippi.net') . ')',
                    'Accept' => 'application/json',
                ])->timeout(3)->get($osmUrl);

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json)) {
                        foreach ($json as $row) {
                            if (isset($row['lat'], $row['lon']) && is_numeric($row['lat']) && is_numeric($row['lon'])) {
                                $lat = (float) $row['lat'];
                                $lng = (float) $row['lon'];
                                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                                    $items[] = [
                                        'lat' => round($lat, 6),
                                        'lng' => round($lng, 6),
                                        'display_name' => (string) ($row['display_name'] ?? "{$lat}, {$lng}"),
                                    ];
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Fallback to GSI
            }

            // 2. Try GSI if no items found
            if (empty($items)) {
                try {
                    $gsiUrl = 'https://msearch.gsi.go.jp/address-search/AddressSearch?' . http_build_query([
                        'q' => $query,
                    ]);

                    $response = Http::timeout(3)->get($gsiUrl);
                    if ($response->successful()) {
                        $json = $response->json();
                        if (is_array($json)) {
                            foreach (array_slice($json, 0, 5) as $row) {
                                $coords = $row['geometry']['coordinates'] ?? null;
                                if (is_array($coords) && count($coords) >= 2 && is_numeric($coords[0]) && is_numeric($coords[1])) {
                                    $lng = (float) $coords[0];
                                    $lat = (float) $coords[1];
                                    if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                                        $items[] = [
                                            'lat' => round($lat, 6),
                                            'lng' => round($lng, 6),
                                            'display_name' => (string) ($row['properties']['title'] ?? "{$lat}, {$lng}"),
                                        ];
                                    }
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore GSI errors
                }
            }

            return $items;
        });

        return response()->json($results);
    }
}
