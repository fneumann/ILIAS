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

use ilDBInterface;
use ilObjUser;
use ilStr;
use ilObject;
use ilDBConstants;

readonly class HeaderTitleRepo
{
    private ilDBInterface $db;
    private ilObjUser $user;
    private int $obj_id;

    public function __construct()
    {
        global $DIC;
        $this->db = $DIC->database();
        $this->user = $DIC->user();
        $this->obj_id = SYSTEM_FOLDER_ID;
    }

    public function getHeaderTitle(): string
    {
        $query = "SELECT title FROM object_translation WHERE obj_id = %s AND lang_code = %s LIMIT 1";
        $result = $this->db->queryF(
            $query,
            [ilDBConstants::T_INTEGER, ilDBConstants::T_TEXT],
            [$this->obj_id, $this->user->getCurrentLanguage()]
        );
        if ($row = $this->db->fetchAssoc($result)) {
            return (string) $row['title'];
        }

        $query = "SELECT title FROM object_translation WHERE obj_id = %s AND lang_default = 1 LIMIT 1";
        $result = $this->db->queryF(
            $query,
            [ilDBConstants::T_INTEGER],
            [$this->obj_id]
        );
        if ($row = $this->db->fetchAssoc($result)) {
            return (string) $row['title'];
        }

        return '';
    }

    /**
     * Get the language codes of languages for which records exist
     * @return string[]
     */
    public function getLangCodes(): array
    {
        $query = "SELECT DISTINCT lang_code FROM object_translation WHERE obj_id = %s";
        $result = $this->db->queryF(
            $query,
            [ilDBConstants::T_INTEGER],
            [$this->obj_id]
        );
        $codes = [];
        while ($row = $this->db->fetchAssoc($result)) {
            $codes[] = (string) $row['lang_code'];
        }
        return $codes;
    }

    public function getRecord(string $lang_code): ?HeaderTitleRecord
    {
        $query = "SELECT * FROM object_translation WHERE obj_id = %s AND lang_code = %s LIMIT 1";
        $result = $this->db->queryF(
            $query,
            [ilDBConstants::T_INTEGER, ilDBConstants::T_TEXT],
            [$this->obj_id, $lang_code]
        );
        if ($row = $this->db->fetchAssoc($result)) {
            return new HeaderTitleRecord(
                (string) $row['lang_code'],
                (string) $row['title'],
                (bool) $row['lang_default']
            );
        }

        return null;
    }

    /**
     * @return HeaderTitleRecord[]
     */
    public function getRecords(): array
    {
        $query = "SELECT * FROM object_translation WHERE obj_id = %s";
        $result = $this->db->queryF(
            $query,
            [ilDBConstants::T_INTEGER],
            [$this->obj_id]
        );
        $records = [];
        while ($row = $this->db->fetchAssoc($result)) {
            $records[] = new HeaderTitleRecord(
                (string) $row['lang_code'],
                (string) $row['title'],
                (bool) $row['lang_default']
            );
        }
        return $records;
    }

    /**
     * Save a record
     * If the record is the default, the default status of all other records is removed
     */
    public function saveRecord(HeaderTitleRecord $record): void
    {
        $this->db->replace(
            'object_translation',
            [
                'obj_id' => [ilDBConstants::T_INTEGER, $this->obj_id],
                'lang_code' => [ilDBConstants::T_TEXT, $record->getLangCode()]
            ],
            [
                'title' => [ilDBConstants::T_TEXT, $record->getTitle()],
                'lang_default' => [ilDBConstants::T_INTEGER, (int) $record->isDefault()]
            ]
        );

        if ($record->isDefault()) {
            $this->db->manipulateF(
                "UPDATE object_translation SET lang_default = 0 WHERE obj_id = %s AND lang_code <> %s",
                [ilDBConstants::T_INTEGER, ilDBConstants::T_TEXT],
                [$this->obj_id, $record->getLangCode()]
            );
        }
    }

    public function deleteRecord(string $lang_code): void
    {
        $query = "DELETE FROM object_translation WHERE obj_id = %s AND lang_code = %s";

        $this->db->manipulateF(
            $query,
            [ilDBConstants::T_INTEGER, ilDBConstants::T_TEXT],
            [$this->obj_id, $lang_code]
        );
    }
}
