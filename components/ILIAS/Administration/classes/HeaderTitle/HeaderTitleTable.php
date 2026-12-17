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

use ILIAS\Data\Order;
use ILIAS\Data\Range;
use ILIAS\UI\URLBuilder;
use ILIAS\UI\URLBuilderToken;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\Data\Factory as DataFactory;
use ILIAS\UI\Component\Table\DataRetrieval;
use Psr\Http\Message\ServerRequestInterface;
use ILIAS\UI\Component\Table\Data as DataTable;
use ILIAS\UI\Implementation\Component\Table\Action\Action;
use ILIAS\Data\URI;
use ILIAS\Administration\HeaderTitleRecord;
use ILIAS\Administration\HeaderTitleRepo;

class HeaderTitleTable implements DataRetrieval
{
    public const ACTION_EDIT = 'showEditForm';
    public const ACTION_DELETE = 'confirmDelete';

    private ?array $records = null;
    private URLBuilder $url_builder;
    private URLBuilderToken $action_parameter_token;
    private URLBuilderToken $row_id_token;

    public function __construct(
        private readonly ServerRequestInterface $http_request,
        private readonly ilLanguage $lng,
        private readonly UIFactory $ui_factory,
        private readonly URI $table_uri,
        private readonly bool $has_write_access,
        private readonly HeaderTitleRepo $repo,
    ) {
        $query_params_namespace = ['administration', 'header_title'];
        $url_builder = new URLBuilder($this->table_uri);
        [
            $this->url_builder,
            $this->action_parameter_token,
            $this->row_id_token
        ] = $url_builder->acquireParameters(
            $query_params_namespace,
            'header_title_table_action',
            'lang_code'
        );
    }

    public function getActionParameterName(): string
    {
        return $this->action_parameter_token->getName();
    }

    public function getRowIdParameterName(): string
    {
        return $this->row_id_token->getName();
    }

    public function getRows(
        ILIAS\UI\Component\Table\DataRowBuilder $row_builder,
        array $visible_column_ids,
        Range $range,
        Order $order,
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): Generator {
        $records = $this->getRecords($range, $order);
        foreach ($records as $record) {
            yield $row_builder->buildDataRow($record['lang_code'], $record);
        }
    }

    private function initRecords(): void
    {
        $this->records ??= $this->repo->getRecords();
    }

    public function getComponent(): DataTable
    {
        return $this->ui_factory->table()
            ->data(
                $this,
                '',
                $this->getColumns()
            )
            ->withActions($this->getActions(
                $this->url_builder,
                $this->action_parameter_token,
                $this->row_id_token
            ))
            ->withId('header_title_table')
            ->withOrder(new Order('language', Order::ASC))
            ->withRange(new Range(0, PHP_INT_MAX)->croppedTo(PHP_INT_MAX))
            ->withRequest($this->http_request);
    }

    public function getTotalRowCount(
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): ?int {
        $this->initRecords();

        return count((array) $this->records);
    }

    private function getRecords(Range $range, Order $order): array
    {
        $this->initRecords();
        $records = array_map(fn(HeaderTitleRecord $record) => [
            'lang_code' => $record->getLangCode(),
            'language' => $this->lng->txt("meta_l_{$record->getLangCode()}"),
            'title' => $record->getTitle(),
            'default' => $record->isDefault()

        ], $this->records);

        [$order_field, $order_direction] = $order->join([], fn($ret, $key, $value) => [$key, $value]);

        usort($records, fn(array $left, array $right): int => ilStr::strCmp(
            $left[$order_field] ?? '',
            $right[$order_field] ?? ''
        ));

        if ($order_direction === Order::DESC) {
            $records = array_reverse($records);
        }

        return $records;
    }

    /**
     * @return Action[]
     */
    public function getActions(URLBuilder $url_builder, URLBuilderToken $action_parameter_token, URLBuilderToken $row_id_token): array
    {
        $actions = [];
        if ($this->has_write_access) {
            $actions['edit'] = $this->ui_factory->table()->action()->single(
                $this->lng->txt('edit'),
                $url_builder->withParameter($action_parameter_token, self::ACTION_EDIT),
                $row_id_token
            )->withAsync();

            $actions['delete'] = $this->ui_factory->table()->action()->single(
                $this->lng->txt('delete'),
                $url_builder->withParameter($action_parameter_token, self::ACTION_DELETE),
                $row_id_token
            )->withAsync();
        }

        return $actions;
    }

    private function getColumns(): array
    {
        $icon_ok = $this->ui_factory->symbol()->icon()->custom(
            'assets/images/standard/icon_ok.svg',
            $this->lng->txt('yes')
        );
        $icon_not_ok = $this->ui_factory->symbol()->icon()->custom(
            'assets/images/standard/icon_not_ok.svg',
            $this->lng->txt('no')
        );

        return [
            'language' => $this->ui_factory->table()->column()->text($this->lng->txt('language')),
            'title' => $this->ui_factory->table()->column()->text($this->lng->txt('title')),
            'default' => $this->ui_factory->table()->column()->boolean($this->lng->txt('default'), $icon_ok, $icon_not_ok)
        ];
    }
}
