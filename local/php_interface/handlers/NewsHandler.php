<?php

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DB\TransactionException;
use Bitrix\Main\Loader;

final class NewsPublication
{
    private const IBLOCK_ID = 3;
    private const OPTION_MODULE = 'vl28.news';
    private const DRAFT = 'draft';
    private const PUBLISHED = 'published';

    public static function beforeAdd(array &$fields): void
    {
        if (
            self::isNews($fields)
            && ($fields['ACTIVE'] ?? 'Y') === 'Y'
            && empty($fields['DATE_ACTIVE_FROM'] ?? $fields['ACTIVE_FROM'] ?? '')
        ) {
            self::setDate($fields, ConvertTimeStamp(time(), 'FULL'));
        }
    }

    public static function beforeUpdate(array &$fields): void
    {
        if (!self::isNews($fields)) {
            return;
        }

        $id = (int) $fields['ID'];
        $news = self::find($id);
        if (!$news) {
            return;
        }

        $state = self::state($id);
        // Existing news have no marker. Their saved publication date is already authoritative.
        if ($state !== self::DRAFT || self::hasPublicationStarted($news)) {
            if ($state === self::DRAFT) {
                self::markPublished($id);
            }
            if (array_key_exists('ACTIVE_FROM', $fields) || array_key_exists('DATE_ACTIVE_FROM', $fields)) {
                self::setDate($fields, (string) $news['ACTIVE_FROM']);
            }
        } elseif (
            ($fields['ACTIVE'] ?? $news['ACTIVE']) === 'Y'
            && empty($fields['DATE_ACTIVE_FROM'] ?? $fields['ACTIVE_FROM'] ?? $news['ACTIVE_FROM'])
        ) {
            self::setDate($fields, ConvertTimeStamp(time(), 'FULL'));
        }
    }

    public static function afterAdd(array &$fields): void
    {
        $id = (int) ($fields['ID'] ?? 0);
        if (!self::isNews($fields) || $id <= 0 || (int) ($fields['RESULT'] ?? 0) !== $id) {
            return;
        }

        $news = self::find($id);
        if ($news) {
            Option::set(self::OPTION_MODULE, (string) $id, self::hasPublicationStarted($news) ? self::PUBLISHED : self::DRAFT);
            self::schedule($news);
        }
    }

    public static function afterUpdate(array &$fields): void
    {
        if (!self::isNews($fields) || ($fields['RESULT'] ?? false) !== true) {
            return;
        }

        $id = (int) $fields['ID'];
        if (self::state($id) === '') {
            return;
        }

        $news = self::find($id);
        if ($news) {
            if (self::hasPublicationStarted($news)) {
                self::markPublished($id);
            }
            self::schedule($news);
        }
    }

    public static function afterDelete(array $fields): void
    {
        if (self::isNews($fields)) {
            Option::delete(self::OPTION_MODULE, ['name' => (string) $fields['ID']]);
        }
    }

    public static function notify(int $id): string
    {
        $agent = self::agentName($id);
        if (!Loader::includeModule('iblock')) {
            return $agent;
        }

        $connection = Application::getConnection();
        $connection->startTransaction();
        try {
            $repeat = self::processNotification($id);
            $connection->commitTransaction();
        } catch (\Throwable $exception) {
            try {
                $connection->rollbackTransaction();
            } catch (TransactionException $nestedRollback) {
                // Mail\Event can leave its nested transaction open if the insert throws.
                $connection->rollbackTransaction();
            }
            throw $exception;
        }

        return $repeat ? $agent : '';
    }

    private static function processNotification(int $id): bool
    {
        if (self::state($id, true) === '') {
            return false;
        }

        $news = self::find($id);
        if (!$news) {
            return false;
        }
        if (!self::hasPublicationStarted($news) || (!empty($news['ACTIVE_TO']) && MakeTimeStamp($news['ACTIVE_TO']) < time())) {
            return true;
        }
        if (!Loader::includeModule('subscribe')) {
            return true;
        }

        $subscribers = \CSubscription::GetList([], ['ACTIVE' => 'Y', 'CONFIRMED' => 'Y']);
        $detailUrl = 'https://vl28.pro/news/' . rawurlencode($news['CODE']) . '/';
        while ($subscriber = $subscribers->Fetch()) {
            if (!\CEvent::Send('SEND_EMAIL_TO_SUBSCRIBERS', 's1', [
                'EMAIL_TO' => $subscriber['EMAIL'],
                'NAME' => $news['NAME'],
                'DETAIL_URL' => $detailUrl,
            ])) {
                throw new \RuntimeException('Unable to queue news notification for element ' . $id);
            }
        }

        // Removing the marker in the same transaction prevents a retry from queuing the emails again.
        Option::delete(self::OPTION_MODULE, ['name' => (string) $id]);

        return false;
    }

    private static function isNews(array $fields): bool
    {
        return (int) ($fields['IBLOCK_ID'] ?? 0) === self::IBLOCK_ID && empty($fields['WF_PARENT_ELEMENT_ID']);
    }

    private static function find(int $id): ?array
    {
        $news = \CIBlockElement::GetList([], [
            'IBLOCK_ID' => self::IBLOCK_ID,
            'ID' => $id,
            'CHECK_PERMISSIONS' => 'N',
        ], false, false, ['ID', 'ACTIVE', 'ACTIVE_FROM', 'ACTIVE_TO', 'NAME', 'CODE'])->Fetch();

        return $news ?: null;
    }

    private static function hasPublicationStarted(array $news): bool
    {
        $now = time();

        return $news['ACTIVE'] === 'Y'
            && (empty($news['ACTIVE_FROM']) || MakeTimeStamp($news['ACTIVE_FROM']) <= $now);
    }

    private static function setDate(array &$fields, string $date): void
    {
        $fields['ACTIVE_FROM'] = $date;
        if (array_key_exists('DATE_ACTIVE_FROM', $fields)) {
            $fields['DATE_ACTIVE_FROM'] = $date;
        }
    }

    private static function state(int $id, bool $lock = false): string
    {
        return (string) Application::getConnection()->queryScalar(
            'SELECT VALUE FROM b_option WHERE ' . self::stateFilter($id) . ($lock ? ' FOR UPDATE' : '')
        );
    }

    private static function markPublished(int $id): void
    {
        Application::getConnection()->queryExecute(
            "UPDATE b_option SET VALUE = '" . self::PUBLISHED . "' WHERE "
            . self::stateFilter($id) . " AND VALUE = '" . self::DRAFT . "'"
        );
    }

    private static function stateFilter(int $id): string
    {
        return "MODULE_ID = '" . self::OPTION_MODULE . "' AND NAME = '" . $id . "'";
    }

    private static function schedule(array $news): void
    {
        if ($news['ACTIVE'] === 'Y') {
            \CAgent::AddAgent(self::agentName((int) $news['ID']), '', 'N', 60, '', 'Y', '', 100, false, false);
        }
    }

    private static function agentName(int $id): string
    {
        return self::class . '::notify(' . $id . ');';
    }
}
