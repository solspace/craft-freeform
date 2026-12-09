<?php

namespace Solspace\Freeform\Elements\Db;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Element\Queries\Exceptions\QueryAbortedException;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Query as SoftQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\SpamReasonRecord;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Services\SubmissionReplyService;

class SubmissionQuery extends ElementQuery
{
    public mixed $formId = null;
    public mixed $userId = null;
    public mixed $form = null;
    public mixed $statusId = null;
    public mixed $incrementalId = null;
    public ?string $sourceUrl = null;
    public ?string $token = null;
    public ?bool $isSpam = null;
    public ?bool $isHidden = false;
    public array $fieldSearch = [];
    public ?string $spamReason = null;
    public bool $skipContent = false;
    public mixed $formSiteId = null;
    protected string $table = Submission::TABLE_STD;
    private mixed $freeformStatus = null;
    private bool $skipContentExplicit = false;
    private bool $loadIndexReplyRecipients = false;
    private bool $submissionQueryPrepared = false;

    public function __construct(mixed $elementType, array $config = [])
    {
        parent::__construct($elementType, $config);

        if ($this->usesCraft6ElementQuery()) {
            $table = Submission::TABLE_STD;
            $this->query->addSelect([
                "{$table}.formId as formId",
                "{$table}.userId as userId",
                "{$table}.statusId as statusId",
                "{$table}.incrementalId as incrementalId",
                "{$table}.token as token",
                "{$table}.isSpam as isSpam",
                "{$table}.isHidden as isHidden",
                "{$table}.ip as ip",
                "{$table}.sourceUrl as sourceUrl",
            ]);
        }
    }

    public function __clone(): void
    {
        parent::__clone();
        $this->submissionQueryPrepared = false;
    }

    public function batch(int $size = 100): iterable
    {
        $query = clone $this;
        if (empty($query->getQuery()->orders)) {
            $query->orderBy('elements.id');
        }

        return $query->lazy($size)->chunk($size)->map(static fn ($elements) => array_values($elements->all()));
    }

    public function formSiteId(mixed $value): self
    {
        $this->formSiteId = $value;

        return $this;
    }

    public function formId(mixed $value): self
    {
        $this->formId = $value;

        return $this;
    }

    public function userId(mixed $value): self
    {
        $this->userId = $value;

        return $this;
    }

    public function form(mixed $value): self
    {
        $this->form = $value;

        return $this;
    }

    public function statusId(mixed $value): self
    {
        $this->statusId = $value;

        return $this;
    }

    public function incrementalId(mixed $value): self
    {
        $this->incrementalId = $value;

        return $this;
    }

    public function sourceUrl(?string $value): self
    {
        $this->sourceUrl = $value;

        return $this;
    }

    public function token(string $value): self
    {
        $this->token = $value;

        return $this;
    }

    public function isSpam(?int $value = null): self
    {
        $this->isSpam = $value;

        return $this;
    }

    public function isHidden(?bool $value = null): self
    {
        $this->isHidden = $value;

        return $this;
    }

    public function skipContent(bool $value): self
    {
        $this->skipContent = $value;
        $this->skipContentExplicit = true;

        return $this;
    }

    /**
     * Craft 6 types {@see PopulateElementEvent::$content} as array.
     * Freeform stores field values in per-form tables, so the element row has no `content` key
     * and Yii would otherwise pass null into the populate event.
     */
    #[\Override]
    public function createElement(array $row): ElementInterface
    {
        if (!\array_key_exists('content', $row) || null === $row['content']) {
            $row['content'] = [];
        }

        return parent::createElement($row);
    }

    public function fieldSearch(array $fieldSearch = []): self
    {
        $this->fieldSearch = $fieldSearch;

        return $this;
    }

    /**
     * @param string $value
     */
    public function spamReason($value): self
    {
        $this->spamReason = $value;

        return $this;
    }

    #[\Override]
    public function getModels(array|string $columns = ['*']): array
    {
        $elements = parent::getModels($columns);
        if ($this->loadIndexReplyRecipients && !$this->asArray) {
            // All Submissions skips content-table joins. Load only email fields for the current page.
            $replies = app(SubmissionReplyService::class);
            $byForm = [];
            foreach ($elements as $submission) {
                if ('pending' === $replies->getReplyState($submission, (bool) $submission->latestReplySentAt) && $replies->canView($submission)) {
                    $byForm[$submission->formId][$submission->id][] = $submission;
                }
            }

            foreach ($byForm as $formId => $submissions) {
                $form = reset($submissions)[0]->getForm();
                $fields = $form?->getLayout()->getFields()->getList(EmailField::class);
                if (!$fields?->count()) {
                    continue;
                }

                $columns = [];
                foreach ($fields as $field) {
                    $columns[] = Submission::getFieldColumnName($field);
                }
                $rows = DB::table(Submission::getContentTableNameStd($form))
                    ->whereIn('id', array_keys($submissions))
                    ->get(['id', ...$columns])
                ;

                foreach ($rows as $row) {
                    foreach ($submissions[$row->id] as $submission) {
                        foreach ($columns as $column) {
                            $submission->{"form_{$formId}__{$column}"} = $row->{$column};
                        }
                    }
                }
            }
        }

        return $elements;
    }

    protected function elementQueryBeforeQuery(): void
    {
        if (!$this->submissionQueryPrepared) {
            if (!$this->prepareSubmissionQuery()) {
                throw new QueryAbortedException();
            }
            $this->submissionQueryPrepared = true;
        }

        parent::elementQueryBeforeQuery();
    }

    protected function prepareSubmissionQuery(): bool
    {
        static $forms;
        static $formHandleToIdMap;
        static $formIdToHandleMap;

        $isCpRequest = request()->isCpRequest();
        $isConsoleRequest = app()->runningInConsole();

        $pathInfo = !$isConsoleRequest ? (string) request()->path() : '';
        $path = '/'.ltrim($pathInfo, '/');
        $normalizedPath = trim($pathInfo, '/');

        $orderClass = 'craft\commerce\elements\Order';
        $commerceAvailable = Plugins::isPluginInstalled('commerce') && Plugins::isPluginEnabled('commerce') && class_exists($orderClass);

        $isElementIndexAction = str_contains($path, 'actions/element-indexes/');
        $isSubmissionElementType = (!$isConsoleRequest) && (Submission::class === request()->post('elementType'));
        $isOrderElementType = $commerceAvailable && (!$isConsoleRequest) && ($orderClass === request()->post('elementType'));
        $isCpSubmissionIndexRequest = $isCpRequest && $isElementIndexAction && $isSubmissionElementType;
        $loadsSubmissionIndexRows = $isCpSubmissionIndexRequest
            && Freeform::getInstance()->isPro()
            && Schema::hasTable(SubmissionReplyRecord::TABLE)
            && \in_array(basename($normalizedPath), ['get-elements', 'get-more-elements'], true);
        $isCpOrderIndexRequest = $isCpRequest && $isElementIndexAction && $isOrderElementType;
        $isCpOrderDetailRequest = $commerceAvailable && $isCpRequest && (bool) preg_match('#^commerce/orders/\d+$#', $normalizedPath);

        // Requested CP table columns (element attributes, field handles, field column names, or field IDs)
        $requestedFieldHandles = [];
        $requestedLookup = [];
        $requestedFieldIdLookup = [];

        // Only table-loading requests may limit content to visible columns.
        // Element actions and explicit content loads need every stored field.
        if (
            $isCpSubmissionIndexRequest
            && !$this->skipContentExplicit
            && \in_array(basename($normalizedPath), ['get-elements', 'get-more-elements', 'count-elements'], true)
        ) {
            $viewState = request()->post('viewState') ?? [];
            if (\is_array($viewState)) {
                $tableColumns = $viewState['tableColumns'] ?? $viewState['columns'] ?? $viewState['attributes'] ?? [];
                if (\is_array($tableColumns)) {
                    foreach ($tableColumns as $tableColumn) {
                        if (\is_string($tableColumn)) {
                            $requestedFieldHandles[] = $tableColumn;
                        } elseif (\is_array($tableColumn)) {
                            $requestedFieldHandles[] = $tableColumn['attribute'] ?? $tableColumn['key'] ?? null;
                        }
                    }
                }
            }

            $requestedFieldHandles = array_values(array_filter(array_unique($requestedFieldHandles)));
            if ($requestedFieldHandles) {
                $normalizedRequestedFieldHandles = [];

                foreach ($requestedFieldHandles as $requestedFieldHandle) {
                    if (!\is_string($requestedFieldHandle)) {
                        continue;
                    }

                    if (preg_match('/^form_\d+__(.+)$/', $requestedFieldHandle, $matches)) {
                        $normalizedRequestedFieldHandles[] = $matches[1];

                        continue;
                    }

                    if (preg_match('/^field:(.+)$/', $requestedFieldHandle, $matches)) {
                        $normalizedRequestedFieldHandles[] = $matches[1];

                        continue;
                    }

                    $normalizedRequestedFieldHandles[] = $requestedFieldHandle;
                }

                $requestedFieldHandles = array_values(array_filter(array_unique($normalizedRequestedFieldHandles)));
            }

            $requestedLookup = $requestedFieldHandles ? array_flip($requestedFieldHandles) : [];

            // CP is sending numeric strings for field IDs. e.g. "20"
            foreach ($requestedFieldHandles as $requested) {
                if (\is_string($requested) && ctype_digit($requested)) {
                    $requestedFieldIdLookup[$requested] = true;
                }
            }

            $source = request()->post('source') ?? request()->query('source');
            if (\is_array($source)) {
                $source = $source[0] ?? null;
            }
            $source = \is_string($source) ? trim($source) : null;

            // If source="*" but Craft has already limited formId to a single allowed form (e.g. [1]), treat it as a single-form query so custom fields can still render safely.
            if ('*' === $source) {
                if (\is_array($this->formId) && 1 === \count($this->formId)) {
                    $this->formId = (int) $this->formId[0];

                    $this->skipContent = false;
                } else {
                    $this->skipContent = true;
                }
            } else {
                $this->skipContent = false;
            }
        }

        if ($isCpOrderIndexRequest || $isCpOrderDetailRequest) {
            $this->skipContent = true;
        }

        if (null === $formHandleToIdMap) {
            $forms = Freeform::getInstance()->forms->getAllForms();
            foreach ($forms as $form) {
                $formHandleToIdMap[$form->getHandle()] = $form->getId();
                $formIdToHandleMap[$form->getId()] = $form->getHandle();
                $forms[$form->getId()] = $form;
            }
        }

        $table = Submission::TABLE_STD;
        $formTable = FormRecord::TABLE_STD;
        $statusTable = StatusRecord::TABLE_STD;

        if (!$this->usesCraft6ElementQuery()) {
            $this->joinElementTable($table);
        }

        if ($this->usesCraft6ElementQuery()) {
            $this->query->join(FormRecord::TABLE_STD.' as '.$formTable, $formTable.'.id', '=', $table.'.formId');
            $this->query->join(StatusRecord::TABLE_STD.' as '.$statusTable, $statusTable.'.id', '=', $table.'.statusId');
        } else {
            $this->query->innerJoin(FormRecord::TABLE.' '.$formTable, "{$formTable}.[[id]] = {$table}.[[formId]]");
            $this->query->innerJoin(StatusRecord::TABLE.' '.$statusTable, "{$statusTable}.[[id]] = {$table}.[[statusId]]");
            $this->subQuery->innerJoin(StatusRecord::TABLE.' sub_'.$statusTable, "sub_{$statusTable}.[[id]] = {$table}.[[statusId]]");
        }

        if ($this->form instanceof Form) {
            $this->form = $this->form->getHandle();
        }

        if ($this->form && isset($formHandleToIdMap[$this->form])) {
            $this->formId = $formHandleToIdMap[$this->form];
        }

        if (!$this->skipContent && !$this->formId && ($this->id || $this->token)) {
            // Apply Craft 6 Query::whereParam filter.
            $formIdQuery = DB::table(Submission::TABLE_STD);
            if ($this->token) {
                SoftQuery::whereParam($formIdQuery, 'token', $this->token);
            } else {
                SoftQuery::whereParam($formIdQuery, 'id', $this->id);
            }

            $this->formId = (int) $formIdQuery->value('formId');
        }

        $select = $this->usesCraft6ElementQuery() ? [] : [
            $table.'.[[formId]]',
            $table.'.[[userId]]',
            $table.'.[[statusId]]',
            $table.'.[[incrementalId]]',
            $table.'.[[token]]',
            $table.'.[[isSpam]]',
            $table.'.[[ip]]',
            $table.'.[[sourceUrl]]',
            $table.'.[[duplicateCheckIdentity]]',
            $table.'.[[replyDismissed]]',
            $table.'.[[hasPurgedReplies]]',
        ];

        $replies = app(SubmissionReplyService::class);
        $loadReplyRecipients = $loadsSubmissionIndexRows && !$this->skipContentExplicit
            && (!$requestedLookup || isset($requestedLookup['replyStatus']))
            && $replies->expectsReplies() && $replies->canSend();
        $this->loadIndexReplyRecipients = $loadReplyRecipients && $this->skipContent;
        $joinedForms = [];
        if (!$this->skipContent) {
            $joinFormIds = [];
            if ($this->formId) {
                if (\is_array($this->formId)) {
                    $joinFormIds = $this->formId;
                } else {
                    $joinFormIds[] = $this->formId;
                }
            } else {
                $joinFormIds = array_values($formHandleToIdMap ?? []);
            }

            $joinFormIds = $this->extractFormIdsWithContent($joinFormIds);

            foreach ($joinFormIds as $formId) {
                $form = $forms[$formId];
                $joinedForms[] = $form;
                $storableFields = $form->getLayout()->getFields()->getExcludedList(NoStorageInterface::class);
                $contentTable = Submission::getContentTableName($form);
                $contentAlias = 'fc'.$formId;

                if ($this->usesCraft6ElementQuery()) {
                    // Laravel applies the connection's table prefix itself, so the prefix token is stripped (not resolved).
                    $this->query->leftJoin(
                        Submission::stripTablePrefixToken($contentTable).' as '.$contentAlias,
                        $contentAlias.'.id',
                        '=',
                        $table.'.id'
                    );
                } else {
                    $this->query->leftJoin("{$contentTable} {$contentAlias}", "[[{$contentAlias}]].[[id]] = [[{$table}]].[[id]]");
                    $this->subQuery->leftJoin("{$contentTable} {$contentAlias}", "[[{$contentAlias}]].[[id]] = [[{$table}]].[[id]]");
                }

                // If the CP request includes numeric field IDs, we can safely treat it as a "requested fields" filter.
                // Otherwise, only treat it as such if we see a match by handle/column name.
                $hasAnyRequestedFieldsOnThisForm = false;

                if ($requestedFieldIdLookup) {
                    $hasAnyRequestedFieldsOnThisForm = true;
                } elseif ($requestedLookup) {
                    foreach ($storableFields as $fieldForDetect) {
                        $handleForDetect = $fieldForDetect->getHandle();
                        $columnForDetect = Submission::getFieldColumnName($fieldForDetect);

                        if (isset($requestedLookup[$handleForDetect]) || isset($requestedLookup[$columnForDetect])) {
                            $hasAnyRequestedFieldsOnThisForm = true;

                            break;
                        }
                    }
                }

                foreach ($storableFields as $field) {
                    $handle = $field->getHandle();
                    $column = Submission::getFieldColumnName($field);

                    $fieldId = null;
                    if (\is_object($field) && method_exists($field, 'getId')) {
                        $fieldId = (string) $field->getId();
                    }

                    if ($hasAnyRequestedFieldsOnThisForm && !($loadReplyRecipients && $field instanceof EmailField)) {
                        $isRequested = ($requestedLookup && (isset($requestedLookup[$handle]) || isset($requestedLookup[$column]))) || ($fieldId && isset($requestedFieldIdLookup[$fieldId]));
                        if (!$isRequested) {
                            continue;
                        }
                    }

                    if ($this->usesCraft6ElementQuery()) {
                        $select[] = "{$contentAlias}.{$column} as form_{$formId}__{$column}";
                    } else {
                        $select[] = "[[{$contentAlias}]].[[{$column}]] as [[form_{$formId}__{$column}]]";
                    }
                }
            }
        }

        if (null !== $this->formId) {
            $this->applyParsedParam($table.'.[[formId]]', $this->formId);
        }

        if ($this->usesCraft6ElementQuery() && $this->query->getConnection()->getSchemaBuilder()->hasColumn(FormRecord::TABLE_STD, 'dateTrashed')) {
            $this->query->whereNull($formTable.'.dateTrashed');
        }

        if (SitesHelper::isEnabled()) {
            $isConsole = app()->runningInConsole();

            // Only apply forms_sites filtering if:
            // - we are NOT in console (CP behavior), OR
            // - the caller explicitly set formSiteId (CLI behavior)
            $formSiteIds = $this->formSiteId;

            if (!$isConsole && null === $formSiteIds) {
                // CP request: default to current CP site
                $site = SitesHelper::getCurrentCpSite();
                $formSiteIds = $site?->id;
            }

            // Console request: if not explicitly passed, DO NOT filter by forms_sites
            if (null !== $formSiteIds) {
                if (!\is_array($formSiteIds)) {
                    $formSiteIds = [(int) $formSiteIds];
                } else {
                    $formSiteIds = array_map('intval', $formSiteIds);
                }

                if ($this->usesCraft6ElementQuery()) {
                    $this->query->join(FormSiteRecord::TABLE.' as form_sites', 'form_sites.formId', '=', $table.'.formId');
                    $this->applySubmissionWhere(['form_sites.siteId' => $formSiteIds]);
                } else {
                    $this->subQuery->innerJoin(
                        FormSiteRecord::TABLE.' form_sites',
                        'form_sites.[[formId]] = '.$table.'.[[formId]]'
                    );

                    $this->subQuery->andWhere(['form_sites.[[siteId]]' => $formSiteIds]);
                }
            }
        }

        if ($this->usesCraft6ElementQuery() && Schema::hasTable(SubmissionReplyRecord::TABLE)) {
            $this->query->addSelect([
                $table.'.duplicateCheckIdentity as duplicateCheckIdentity',
                $table.'.replyDismissed as replyDismissed',
                $table.'.hasPurgedReplies as hasPurgedReplies',
            ]);
        }

        if ($loadsSubmissionIndexRows && $this->usesCraft6ElementQuery()) {
            $latestReply = SubmissionReplyRecord::sentReplies()
                ->select('sentAt')
                ->whereColumn('submissionId', $table.'.id')
                ->limit(1)
            ;
            $this->query->selectSub($latestReply, 'latestReplySentAt');
        }

        if ($this->usesCraft6ElementQuery()) {
            foreach ($select as $column) {
                if (!\is_string($column) || !str_contains($column, 'form_')) {
                    continue;
                }

                $this->query->addSelect($column);
            }
        } else {
            $this->query->select($select);
        }

        // CP criteria and element-index context are client-controlled. Always
        // intersect requested forms with the current user's readable forms.
        if ($isCpRequest && !$isConsoleRequest) {
            $allowedFormIds = Freeform::getInstance()->forms->getAllowedReadFormIds();
            $this->applySubmissionWhere([$table.'.[[formId]]' => $allowedFormIds]);
        }

        if ($this->statusId) {
            $this->applyParsedParam($table.'.[[statusId]]', $this->statusId);
        }

        if ($this->userId) {
            $this->applyParsedParam($table.'.[[userId]]', $this->userId);
        }

        if ($this->incrementalId) {
            $this->applyParsedParam($table.'.[[incrementalId]]', $this->incrementalId);
        }

        if (null !== $this->sourceUrl) {
            $this->applyParsedParam($table.'.[[sourceUrl]]', $this->sourceUrl);
        }

        if (null !== $this->token) {
            $this->applyParsedParam($table.'.[[token]]', $this->token);
        }

        if (null !== $this->isSpam) {
            $this->applyParsedParam($table.'.[[isSpam]]', $this->isSpam);
        }

        if (null !== $this->isHidden) {
            $this->applyParsedParam($table.'.[[isHidden]]', $this->isHidden);
        }

        $this->applySpamReasonFilter();

        if (!$this->usesCraft6ElementQuery() && $this->status) {
            $this->freeformStatus = $this->status;
            $this->status = null;

            if (\is_array($this->freeformStatus)) {
                if (isset($this->freeformStatus[0]) && 'enabled' === $this->freeformStatus[0]) {
                    $this->freeformStatus = null;
                }
            }
        }

        if ($this->freeformStatus) {
            $statusHandleColumn = $this->usesCraft6ElementQuery()
                ? "{$statusTable}.handle"
                : "sub_{$statusTable}.[[handle]]";

            $this->applyParsedParam($statusHandleColumn, $this->freeformStatus);
        }

        if ($this->usesCraft6ElementQuery()) {
            $this->prepareOrderBy($joinedForms);
            $this->prepareFieldSearch($joinedForms);

            return true;
        }

        $customSortTables = [
            'status' => "{$statusTable}.[[name]]",
            'form' => "{$formTable}.[[name]]",
        ];

        if (\is_array($this->orderBy)) {
            // reset the order by array to a single element
            $this->orderBy = \array_slice($this->orderBy, 0, 1, true);
        }

        foreach ($customSortTables as $column => $columnUpdate) {
            if (isset($this->orderBy[$column])) {
                $sortOrder = $this->orderBy[$column];

                unset($this->orderBy[$column]);
                $this->query->orderBy([$columnUpdate => $sortOrder]);
            }
        }

        $this->prepareOrderBy($joinedForms);
        $this->prepareFieldSearch($joinedForms);

        return true;
    }

    private function applySpamReasonFilter(): void
    {
        $table = Submission::TABLE_STD;
        $spamReasonTable = SpamReasonRecord::TABLE_STD;
        if (!empty($this->spamReason)) {
            if ($this->usesCraft6ElementQuery()) {
                $this->query->whereExists(function ($query) use ($spamReasonTable, $table): void {
                    $query->selectRaw('1')->from($spamReasonTable)
                        ->whereColumn($spamReasonTable.'.submissionId', $table.'.id')
                        ->where($spamReasonTable.'.reasonType', $this->spamReason)
                    ;
                });
            } else {
                $this->query->innerJoin(
                    SpamReasonRecord::TABLE." {$spamReasonTable}",
                    "{$spamReasonTable}.[[submissionId]] = {$table}.[[id]] AND {$spamReasonTable}.[[reasonType]] = :spamReason",
                    ['spamReason' => $this->spamReason]
                );
            }
        }
    }

    private function usesCraft6ElementQuery(): bool
    {
        return is_a($this, ElementQuery::class);
    }

    /**
     * Apply Craft 6 Query::whereParam on ElementQuery;
     * Yii ElementQuery keeps FQCN craft\helpers\Db::parseParam (no whereParam).
     */
    private function applyParsedParam(string $column, mixed $value): void
    {
        if ($this->usesCraft6ElementQuery()) {
            SoftQuery::whereParam($this->query, $this->normalizeSqlColumn($column), $value);

            return;
        }

        $param = \craft\helpers\Db::parseParam($column, $value);
        if ($param) {
            $this->subQuery->andWhere($param);
        }
    }

    private function applySubmissionWhere(mixed $condition): void
    {
        if ($this->usesCraft6ElementQuery()) {
            $this->applyCraft6Where($condition);

            return;
        }

        $this->subQuery->andWhere($condition);
    }

    private function applyCraft6Where(mixed $condition): void
    {
        $this->applyConditionTo($this->query, $condition);
    }

    /**
     * Applies a Yii-style condition array to a Laravel query builder.
     */
    private function applyConditionTo(Builder $builder, mixed $condition): void
    {
        $apply = function (Builder $query, mixed $condition) use (&$apply): void {
            if (!$condition) {
                return;
            }
            if (\is_array($condition) && !\array_is_list($condition)) {
                foreach ($condition as $column => $value) {
                    $column = $this->normalizeSqlColumn((string) $column);
                    if (\is_array($value)) {
                        $query->whereIn($column, $value);
                    } elseif (null === $value) {
                        $query->whereNull($column);
                    } else {
                        $query->where($column, $value);
                    }
                }

                return;
            }
            if (\is_array($condition)) {
                $operator = strtolower((string) $condition[0]);
                if (\in_array($operator, ['and', 'or', 'not'], true)) {
                    if ('not' === $operator) {
                        $query->whereNot(static fn ($nested) => $apply($nested, $condition[1]));
                    } else {
                        $query->where(static function ($nested) use ($condition, $operator, $apply): void {
                            foreach (\array_slice($condition, 1) as $part) {
                                $method = 'or' === $operator ? 'orWhere' : 'where';
                                $nested->{$method}(static fn ($branch) => $apply($branch, $part));
                            }
                        });
                    }

                    return;
                }
                if (isset($condition[1]) && \array_key_exists(2, $condition)) {
                    $column = $this->normalizeSqlColumn((string) $condition[1]);
                    if (\in_array($operator, ['in', 'not in'], true)) {
                        $method = 'in' === $operator ? 'whereIn' : 'whereNotIn';
                        $query->{$method}($column, (array) $condition[2]);
                    } else {
                        $query->where($column, $operator, $condition[2]);
                    }

                    return;
                }
            }
            if (\is_string($condition)) {
                $query->whereRaw($condition);

                return;
            }

            throw new \InvalidArgumentException('Unsupported submission query condition.');
        };
        $apply($builder, $condition);
    }

    private function normalizeSqlColumn(string $column): string
    {
        return str_replace(['[[', ']]'], '', $column);
    }

    private function extractFormIdsWithContent(array $formIds): array
    {
        $distinct = DB::table(Submission::TABLE_STD.' as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->where('s.isSpam', (bool) $this->isSpam)
            ->whereIn('s.formId', $formIds)
            ->whereNull('e.dateDeleted')
            ->groupBy('s.formId')
            ->pluck('s.formId')
            ->all()
        ;

        return \array_slice($distinct, 0, 50);
    }

    private function prepareOrderBy(array $joinedForms): void
    {
        if ($this->usesCraft6ElementQuery()) {
            $columns = [
                'form' => FormRecord::TABLE_STD.'.name',
                'status' => StatusRecord::TABLE_STD.'.name',
            ];

            foreach ($this->query->orders ?? [] as $index => $order) {
                $column = $order['column'] ?? null;
                if (\is_string($column) && isset($columns[$column])) {
                    $this->query->orders[$index]['column'] = $columns[$column];
                }
            }

            return;
        }

        if (empty($this->orderBy) || !\is_array($this->orderBy)) {
            return;
        }

        $orderExceptions = ['title', 'score'];

        $prefixedOrderList = [];
        foreach ($this->orderBy as $key => $sortDirection) {
            if (preg_match('/\(\)$/', $key)) {
                $prefixedOrderList[$key] = $sortDirection;

                continue;
            }

            if (\in_array($key, $orderExceptions, true) || preg_match('/^[a-z0-9_]+\./i', $key)) {
                $prefixedOrderList[$key] = $sortDirection;

                continue;
            }

            if ('spamReasons' === $key) {
                continue;
            }

            $column = $this->extractColumnName($joinedForms, $key);
            if ($column) {
                $prefixedOrderList[$column] = $sortDirection;
            } else {
                $prefixedOrderList[Submission::TABLE_STD.'.[['.$key.']]'] = $sortDirection;
            }
        }

        $this->orderBy = $prefixedOrderList;
    }

    /**
     * Parses the fieldSearch variable and attaches the WHERE conditions to the query.
     *
     * @param Form[] $joinedForms
     */
    private function prepareFieldSearch(array $joinedForms): void
    {
        if (!$this->fieldSearch) {
            return;
        }

        foreach ($this->fieldSearch as $handle => $term) {
            $columns = $this->extractMatchingColumnNames($joinedForms, $handle);
            if (!$columns) {
                continue;
            }

            // Apply Query::whereParam OR across matching columns.
            if ($this->usesCraft6ElementQuery()) {
                $this->query->where(function (Builder $nested) use ($columns, $term): void {
                    foreach ($columns as $i => $column) {
                        SoftQuery::whereParam(
                            $nested,
                            $this->normalizeSqlColumn((string) $column),
                            $term,
                            boolean: 0 === $i ? 'and' : 'or',
                        );
                    }
                });

                continue;
            }

            $condition = array_map(
                static fn ($column) => \craft\helpers\Db::parseParam($column, $term),
                $columns
            );
            $condition = array_filter($condition);
            if (\count($condition)) {
                $this->applySubmissionWhere(array_merge(['or'], $condition));
            }
        }
    }

    /**
     * @param Form[] $joinedForms
     */
    private function extractColumnName(array $joinedForms, ?string $handle): ?string
    {
        $matching = $this->extractMatchingColumnNames($joinedForms, $handle);

        return reset($matching);
    }

    private function extractMatchingColumnNames(array $joinedForms, ?string $handle): array
    {
        $matchingColumnNames = [];
        foreach ($joinedForms as $form) {
            $field = $form->get($handle);
            if (!$field) {
                continue;
            }

            $tableName = 'fc'.$form->getId();
            $columnName = Submission::getFieldColumnName($field);

            $matchingColumnNames[] = "[[{$tableName}]].[[{$columnName}]]";
        }

        return $matchingColumnNames;
    }
}
