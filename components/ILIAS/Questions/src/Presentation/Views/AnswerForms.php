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

namespace ILIAS\Questions\Presentation\Views;

use ILIAS\Questions\AnswerForm\Capabilities\RequiredCapabilities;
use ILIAS\Questions\AnswerForm\Properties as AnswerFormProperties;
use ILIAS\Questions\Attempt\Repository as AttemptRepository;
use ILIAS\Questions\Presentation\Definitions\ViewConfiguration;
use ILIAS\Questions\Question\Persistence\Repository as QuestionRepository;
use ILIAS\Questions\Question\Question;
use ILIAS\Data\URI;
use ILIAS\Data\UUID\Uuid;
use ILIAS\Language\Language;
use ILIAS\Refinery\Factory as Refinery;
use ILIAS\UI\Component\Component;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\UICore\GlobalTemplate;

/**
 * Allows consumers to use answer forms directly. The answer forms of an owner
 * are held together by one question without page. This question is an
 * implementation detail and MUST NOT be exposed to the consumer.
 */
class AnswerForms
{
    private ?Question $container = null;

    public function __construct(
        private readonly Language $lng,
        private readonly Refinery $refinery,
        private readonly UIFactory $ui_factory,
        private readonly GlobalTemplate $global_tpl,
        private readonly QuestionRepository $questions_repository,
        private readonly AttemptRepository $attempt_repository,
        private readonly RequiredCapabilities $required_capabilities,
        private readonly Edit $edit_view,
        private readonly int $owner_obj_id
    ) {
    }

    /**
     * @return array<string, AnswerFormProperties> The keys are the string
     * representations of the answer form ids.
     */
    public function getAll(): array
    {
        return $this->getContainer()?->getAllAnswerFormProperties() ?? [];
    }

    /**
     * Runs the creation of an answer form. All requests of the process are sent
     * to the $base_uri, after saving or canceling the user is sent to the
     * $return_uri.
     */
    public function create(
        URI $base_uri,
        URI $return_uri
    ): array|Component {
        $this->container = $this->getContainer()
            ?? $this->questions_repository->createAnswerFormContainerFor(
                $this->owner_obj_id
            );

        return $this->edit_view->getCreateAnswerFormWithoutPage(
            $base_uri,
            $return_uri,
            $this->container
        );
    }

    /**
     * Runs the editing of an answer form. All requests of the process are sent
     * to the $base_uri, it thus MUST identify the answer form.
     */
    public function edit(
        URI $base_uri,
        Uuid $answer_form_id
    ): array|Component {
        $answer_form_properties = $this->getAnswerFormProperties($answer_form_id);

        return $this->edit_view->getEditAnswerForm(
            $base_uri,
            $this->getContainer(),
            $answer_form_properties,
            $answer_form_properties->getDefinition()
        );
    }

    /**
     * Shows an answer form ready to be answered. Responses are not stored.
     */
    public function show(
        Uuid $answer_form_id
    ): array|Component {
        $answer_form_properties = $this->getAnswerFormProperties($answer_form_id);

        return $this->required_capabilities
            ->getParticipantViewProvider()
            ->getParticipantView($answer_form_properties)
            ->show(
                $this->global_tpl,
                $this->lng,
                $this->refinery,
                $this->ui_factory,
                $this->required_capabilities,
                new ViewConfiguration(true, false, false, false),
                $answer_form_properties,
                $this->attempt_repository->getAttemptFromPreviewData(
                    $this->getContainer(),
                    ''
                ),
                null
            );
    }

    public function delete(
        Uuid $answer_form_id
    ): void {
        $this->getAnswerFormProperties($answer_form_id);

        $this->questions_repository->update([
            $this->getContainer()->withoutDeletedAnswerForms(
                array_diff(
                    array_keys($this->getAll()),
                    [$answer_form_id->toString()]
                )
            )
        ]);
        $this->container = null;
    }

    /**
     * MUST be called by the consumer when the owner is deleted.
     */
    public function deleteAll(): void
    {
        $this->container = null;
        while (($container = $this->getContainer()) !== null) {
            $this->questions_repository->delete([$container]);
            $this->container = null;
        }
    }

    private function getContainer(): ?Question
    {
        return $this->container ??= $this->questions_repository
            ->getAnswerFormContainerFor($this->owner_obj_id);
    }

    private function getAnswerFormProperties(
        Uuid $answer_form_id
    ): AnswerFormProperties {
        return $this->getAll()[$answer_form_id->toString()]
            ?? throw new \OutOfBoundsException(
                'The answer form does not exist or belongs to another owner.'
            );
    }
}
