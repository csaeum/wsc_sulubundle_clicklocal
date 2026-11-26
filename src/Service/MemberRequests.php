<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Schaufenster Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluSchaufenster\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * The entries of the contact form of one member ("Meine Anfragen"). Everything is bound to the form id of the
 * member the caller passes in, which the controller takes from the logged-in user, never from the request:
 * the form bundle only knows one global right, so this is the only guard between members.
 */
class MemberRequests
{
    /** Longest message shown in the list, the rest is cut (the full text is in the mail) */
    private const MESSAGE_LENGTH = 400;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(Mitglied $mitglied, int $page, int $limit): array
    {
        $formId = $mitglied->getFormId();
        if (null === $formId) {
            return ['items' => [], 'total' => 0];
        }

        $limit = \max(1, \min(100, $limit));
        $offset = (\max(1, $page) - 1) * $limit;

        /** @var list<array{id: int|string, created: string, data: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, created, data FROM fo_dynamics WHERE formId = ? ORDER BY created DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
            [$formId],
            [ParameterType::INTEGER],
        );
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM fo_dynamics WHERE formId = ?', [$formId], [ParameterType::INTEGER]);

        return ['items' => \array_map($this->toItem(...), $rows), 'total' => $total];
    }

    /**
     * @return bool false when the entry does not belong to the member's form (nothing is deleted then)
     */
    public function delete(Mitglied $mitglied, int $id): bool
    {
        $formId = $mitglied->getFormId();
        if (null === $formId) {
            return false;
        }

        return $this->connection->executeStatement('DELETE FROM fo_dynamics WHERE id = ? AND formId = ?', [$id, $formId], [ParameterType::INTEGER, ParameterType::INTEGER]) > 0;
    }

    /**
     * @param array{id: int|string, created: string, data: string|null} $row
     *
     * @return array<string, mixed>
     */
    private function toItem(array $row): array
    {
        $data = \json_decode((string) $row['data'], true);
        $data = \is_array($data) ? $data : [];
        $text = static fn (string $key): string => \is_string($data[$key] ?? null) ? $data[$key] : '';

        $message = $text('textarea');
        if (\mb_strlen($message) > self::MESSAGE_LENGTH) {
            $message = \mb_substr($message, 0, self::MESSAGE_LENGTH) . ' …';
        }

        return [
            'id' => (int) $row['id'],
            'created' => $row['created'],
            'name' => $text('text'),
            'email' => $text('email'),
            'message' => $message,
        ];
    }
}
