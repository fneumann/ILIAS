<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);

namespace ILIAS\Administration;

use ilCtrl;
use ilGlobalTemplateInterface;
use ilLanguage;
use ilStr;
use ilToolbarGUI;
use HeaderTitleTable;
use ILIAS\Data\Factory as DataFactory;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\UI\Renderer as UIRenderer;
use ILIAS\UI\Component\Modal\Modal;
use ILIAS\UI\Component\Modal\RoundTrip as RoundTripModal;
use ILIAS\Refinery\Constraint;
use Psr\Http\Message\ServerRequestInterface;
use ILIAS\HTTP\GlobalHttpState;
use ILIAS\Refinery\Factory as Refinery;
use ILIAS\Filesystem\Stream\Streams;

/**
 * GUI to change the header title of the installation
 *
 * @ilCtrl_isCalledBy   ILIAS\Administration\HeaderTitleGUI: ilObjGeneralSettingsGUI
 */
readonly class HeaderTitleGUI
{
    private const int TITLE_MAX_LENGTH = 255;

    public function __construct(
        private ilCtrl $ctrl,
        private ilGlobalTemplateInterface $tpl,
        private ilLanguage $lng,
        private GlobalHttpState $http,
        private Refinery $refinery,
        private UIFactory $ui_factory,
        private UIRenderer $ui_renderer,
        private ilToolbarGUI $toolbar,
        private HeaderTitleRepo $repo,
        private bool $has_write_access,
    ) {
    }

    public function getUnsafeGetCommands(): array
    {
        return [
            'executeTableAction',
        ];
    }

    public function getSafePostCommands(): array
    {
        return [];
    }

    public function executeCommand(): void
    {
        // needed for the language names (meta_l_*)
        $this->lng->loadLanguageModule('meta');
        $this->lng->loadLanguageModule('administration');

        $cmd = $this->ctrl->getCmd("view");
        switch ($cmd) {
            case 'view':
                $this->view();
                break;

            case 'add':
            case 'edit':
            case 'delete':
                if ($this->has_write_access) {
                    $this->$cmd();
                }
                break;
            case 'executeTableAction':
                if ($this->has_write_access) {
                    $this->executeTableActionCommand();
                }
                break;
        }
    }

    /**
     * Show the table of header titles
     */
    public function view(): void
    {
        $this->show();
    }

    /**
     * Show the toolbar and the table, optionally with an already processed modal
     */
    private function show(?RoundTripModal $add_modal = null, ?RoundTripModal $edit_modal = null): void
    {
        $components = [$this->getTable()->getComponent()];

        if ($this->has_write_access) {
            $languages = $this->selectableLanguages();
            $add_modal ??= $this->getAddModal($languages);

            $this->toolbar->addComponent(
                $this->ui_factory->button()->primary(
                    $this->lng->txt('add'),
                    $add_modal->getShowSignal()
                )->withUnavailableAction($languages === [])
            );
            $components[] = $add_modal;

            if ($edit_modal !== null) {
                $components[] = $edit_modal;
            }
        }

        $this->tpl->setContent($this->ui_renderer->render($components));
    }

    private function getTitleMaxLengthConstraint(): Constraint
    {
        // Text::withMaxLength() counts bytes and throws an exception for longer values,
        // so titles with multibyte characters need a separate constraint
        return $this->refinery->custom()->constraint(
            static fn(string $title): bool => ilStr::strLen($title) <= self::TITLE_MAX_LENGTH,
            static fn(callable $txt, $value): string => $txt('not_max_length', self::TITLE_MAX_LENGTH)
        );
    }

    /**
     * @param array<string, string> $languages language code => language name
     */
    private function getAddModal(array $languages): RoundTripModal
    {
        $field = $this->ui_factory->input()->field();

        return $this->ui_factory->modal()->roundtrip(
            $this->lng->txt('add_header_title'),
            null,
            [
                'lang_code' => $field->select($this->lng->txt('language'), $languages)
                    ->withRequired(true),
                'title' => $field->text($this->lng->txt('title'))
                    ->withRequired(true)
                    ->withAdditionalTransformation($this->getTitleMaxLengthConstraint()),
                'default' => $field->checkbox($this->lng->txt('default'))
            ],
            $this->ctrl->getFormAction($this, 'add')
        )->withSubmitLabel($this->lng->txt('save'));
    }

    private function getEditModal(HeaderTitleRecord $record): RoundTripModal
    {
        $field = $this->ui_factory->input()->field();

        $this->ctrl->setParameter($this, 'lang_code', $record->getLangCode());
        $form_action = $this->ctrl->getFormAction($this, 'edit');
        $this->ctrl->setParameter($this, 'lang_code', null);

        return $this->ui_factory->modal()->roundtrip(
            $this->lng->txt('change_header_title') . ': ' . $this->lng->txt("meta_l_{$record->getLangCode()}"),
            null,
            [
                'title' => $field->text($this->lng->txt('title'))
                    ->withRequired(true)
                    ->withValue($record->getTitle())
                    ->withAdditionalTransformation($this->getTitleMaxLengthConstraint()),
                'default' => $field->checkbox($this->lng->txt('default'))
                    ->withValue($record->isDefault())
            ],
            $form_action
        )->withSubmitLabel($this->lng->txt('save'));
    }

    /**
     * Process the modal for adding a record
     */
    private function add(): void
    {
        $languages = $this->selectableLanguages();
        if ($languages === []) {
            $this->ctrl->redirect($this, 'view');
        }

        $modal = $this->getAddModal($languages)->withRequest($this->http->request());
        $data = $modal->getData();
        if ($data === null) {
            $this->show($modal->withOnLoad($modal->getShowSignal()));
            return;
        }

        $this->repo->saveRecord(
            new HeaderTitleRecord($data['lang_code'], $data['title'], $data['default'])
        );

        $this->tpl->setOnScreenMessage('success', $this->lng->txt('saved_successfully'), true);
        $this->ctrl->redirect($this, 'view');
    }

    /**
     * Process the modal for editing a record
     */
    private function edit(): void
    {
        $lang_code = $this->http->wrapper()->query()->retrieve(
            'lang_code',
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->string(),
                $this->refinery->always('')
            ])
        );

        $record = $this->repo->getRecord($lang_code);
        if ($record === null) {
            $this->ctrl->redirect($this, 'view');
        }

        $modal = $this->getEditModal($record)->withRequest($this->http->request());
        $data = $modal->getData();
        if ($data === null) {
            $this->show(null, $modal->withOnLoad($modal->getShowSignal()));
            return;
        }

        $this->repo->saveRecord(
            new HeaderTitleRecord($record->getLangCode(), $data['title'], $data['default'])
        );

        $this->tpl->setOnScreenMessage('success', $this->lng->txt('saved_successfully'), true);
        $this->ctrl->redirect($this, 'view');
    }

    private function getTable(): HeaderTitleTable
    {
        $table_uri = (new DataFactory())->uri(
            ILIAS_HTTP_PATH . '/' . $this->ctrl->getLinkTarget($this, 'executeTableAction')
        );

        return new HeaderTitleTable(
            $this->http->request(),
            $this->lng,
            $this->ui_factory,
            $table_uri,
            $this->has_write_access,
            $this->repo
        );
    }

    private function executeTableActionCommand(): void
    {
        $table = $this->getTable();
        $action = $this->http->wrapper()->query()->retrieve(
            $table->getActionParameterName(),
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->string(),
                $this->refinery->always('')
            ])
        );

        match ($action) {
            HeaderTitleTable::ACTION_EDIT => $this->showEditModal($table),
            HeaderTitleTable::ACTION_DELETE => $this->confirmDelete($table),
            default => $this->ctrl->redirect($this, 'view'),
        };
    }

    private function showEditModal(HeaderTitleTable $table): void
    {
        $lang_codes = $this->http->wrapper()->query()->retrieve(
            $table->getRowIdParameterName(),
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->string()),
                $this->refinery->custom()->transformation(fn($v): array => is_string($v) ? [$v] : []),
                $this->refinery->always([])
            ])
        );

        $lang_code = $lang_codes[0] ?? '';
        $record = $this->repo->getRecord($lang_code);
        if ($record === null) {
            $this->http->close();
        }

        $this->sendAsyncModal($this->getEditModal($record));
    }

    private function confirmDelete(HeaderTitleTable $table): void
    {
        $lang_codes = $this->http->wrapper()->query()->retrieve(
            $table->getRowIdParameterName(),
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->string()),
                $this->refinery->custom()->transformation(fn($v): array => is_string($v) ? [$v] : []),
                $this->refinery->always([])
            ])
        );

        $items = [];
        foreach ($lang_codes as $lang_code) {
            $items[] = $this->ui_factory->modal()->interruptiveItem()->standard(
                $lang_code,
                $this->lng->txt("meta_l_{$lang_code}")
            );
        }

        $modal = $this->ui_factory->modal()->interruptive(
            $this->lng->txt('confirm'),
            $this->lng->txt('info_delete_sure'),
            $this->ctrl->getFormAction($this, 'delete')
        )->withAffectedItems($items);

        $this->sendAsyncModal($modal);
    }

    private function sendAsyncModal(Modal $modal): void
    {
        $this->http->saveResponse(
            $this->http->response()->withBody(
                Streams::ofString(
                    $this->ui_renderer->renderAsync($modal)
                )
            )
        );
        $this->http->sendResponse();
        $this->http->close();
    }

    private function delete(): void
    {
        $lang_codes = $this->http->wrapper()->post()->retrieve(
            'interruptive_items',
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->string()),
                $this->refinery->always([])
            ])
        );

        foreach ($lang_codes as $lang_code) {
            $this->repo->deleteRecord($lang_code);
        }

        if ($lang_codes !== []) {
            $this->tpl->setOnScreenMessage('success', $this->lng->txt('msg_obj_modified'), true);
        }

        $this->ctrl->redirect($this, 'view');
    }

    /**
     * Get the installed languages for which no record exists
     * @return array<string, string> language code => language name
     */
    private function selectableLanguages(): array
    {
        $langs = [];
        foreach (array_diff($this->lng->getInstalledLanguages(), $this->repo->getLangCodes()) as $lang) {
            $langs[$lang] = $this->lng->txt("meta_l_{$lang}");
        }
        asort($langs);
        return $langs;
    }
}
