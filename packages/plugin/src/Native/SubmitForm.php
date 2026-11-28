<?php

namespace Solspace\Freeform\Native;

use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Solspace\Freeform\Fields\Implementations\TextField;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\template;

final class SubmitForm
{
    public function __construct(private Forms $forms, private Elements $elements) {}

    public function show(Request $request, string $handle): Response
    {
        return response(template('freeform-native/form', [
            'form' => $this->forms->publicForm($handle),
            'submitted' => $request->session()->has('freeform-submitted'),
            'errors' => $request->session()->get('errors')?->getBag('default')->toArray() ?? [],
        ], templateMode: TemplateMode::Site));
    }

    public function submit(Request $request, string $handle): JsonResponse|RedirectResponse
    {
        $form = $this->forms->publicForm($handle);
        $fields = $form['layout']['fields'];
        abort_if(count($form['layout']['pages']) > 1, 422);
        foreach ($fields as $field) {
            abort_unless(TextField::class === $field['typeClass'], 422);
        }

        $rules = [];
        foreach ($fields as $field) {
            $properties = $field['properties'];
            $rules[$properties['handle']] = [
                ($properties['required'] ?? false) ? 'required' : 'nullable',
                'string',
                'max:'.max(1, (int) (($properties['maxLength'] ?? null) ?: 65535)),
            ];
        }

        $values = $request->validate($rules);
        $id = null;
        if ($form['settings']['general']['storeData'] ?? true) {
            $id = $this->store($request, $form, $values);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'submissionId' => $id], 201);
        }

        return redirect()->route('freeform.native.form', ['handle' => $handle], 303)
            ->with('freeform-submitted', true);
    }

    private function store(Request $request, array $form, array $values): int
    {
        $fields = $form['layout']['fields'];
        $general = $form['settings']['general'];
        $tableName = $this->tableName($form);
        $content = [];
        foreach ($fields as $field) {
            $handle = $field['properties']['handle'];
            $content[$this->fieldColumn($handle, $field['id'])] = $values[$handle] ?? null;
        }

        return Cache::lock('freeform-native-submission', 30)->block(5, function () use ($request, $form, $content, $general, $tableName): int {
            $this->ensureContentTable($tableName, array_keys($content));

            return DB::transaction(function () use ($request, $form, $content, $general, $tableName): int {
                $element = new SubmissionElement([
                    'siteId' => Sites::getCurrentSite()->id,
                    'title' => $form['name'],
                ]);
                if (!$this->elements->saveElement($element, updateSearchIndex: false)) {
                    throw new \RuntimeException('Could not save the Freeform submission element.');
                }

                DB::table('freeform_submissions')->insert([
                    'id' => $element->id,
                    'formId' => $form['id'],
                    'userId' => currentUser()?->getCraftUserId(),
                    'statusId' => $general['defaultStatus'] ?: null,
                    'incrementalId' => DB::table('freeform_submissions')->max('incrementalId') + 1,
                    'token' => Str::random(40),
                    'ip' => ($general['collectIpAddresses'] ?? false) ? $request->ip() : null,
                    'dateCreated' => now(),
                    'dateUpdated' => now(),
                    'uid' => $element->uid,
                ]);
                DB::table($tableName)->insert(['id' => $element->id] + $content);

                return $element->id;
            });
        });
    }

    private function ensureContentTable(string $name, array $columns): void
    {
        if (!Schema::hasTable($name)) {
            Schema::create($name, static function (Blueprint $table) use ($columns): void {
                $table->unsignedInteger('id')->primary();
                $table->foreign('id')->references('id')->on('freeform_submissions')->cascadeOnDelete();
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
            });

            return;
        }

        $missing = array_diff($columns, Schema::getColumnListing($name));
        if ($missing) {
            Schema::table($name, static function (Blueprint $table) use ($missing): void {
                foreach ($missing as $column) {
                    $table->text($column)->nullable();
                }
            });
        }
    }

    private function tableName(array $form): string
    {
        $handle = preg_replace('/([a-z\d])([A-Z])/', '$1_$2', $form['handle']);
        $handle = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $handle));
        $length = 36 - strlen(DB::getTablePrefix());
        $handle = trim(substr(trim($handle, '_'), 0, $length), '-_');

        return "freeform_submissions_{$handle}_{$form['id']}";
    }

    private function fieldColumn(string $handle, int $id): string
    {
        return trim(substr(Str::snake(str_replace('-', '_', $handle)), 0, 50), '-_').'_'.$id;
    }
}
