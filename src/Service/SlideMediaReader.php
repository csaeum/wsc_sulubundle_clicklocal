<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * What the slide rules need to know about a file in the media library: the folder, the type, the size and the
 * pixels of the current version.
 */
class SlideMediaReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{collection: int, mime: string, bytes: int, width: int, height: int}|null null when there is no such media
     */
    public function describe(int $mediaId): ?array
    {
        /** @var array{collection: int|string, mime: string|null, bytes: int|string|null, properties: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT m.idCollections AS collection, fv.mimeType AS mime, fv.size AS bytes, fv.properties AS properties'
            . ' FROM me_media m'
            . ' JOIN me_files f ON f.idMedia = m.id'
            . ' JOIN me_file_versions fv ON fv.idFiles = f.id AND fv.version = f.version'
            . ' WHERE m.id = ?',
            [$mediaId],
            [ParameterType::INTEGER],
        );
        if (false === $row) {
            return null;
        }

        $properties = \json_decode((string) $row['properties'], true);
        $properties = \is_array($properties) ? $properties : [];

        return [
            'collection' => (int) $row['collection'],
            'mime' => (string) $row['mime'],
            'bytes' => (int) $row['bytes'],
            'width' => (int) ($properties['width'] ?? 0),
            'height' => (int) ($properties['height'] ?? 0),
        ];
    }

    /**
     * The media folder of a member (key "mitglied-<id>", set when the member is created).
     */
    public function memberCollectionId(int $mitgliedId): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM me_collections WHERE collection_key = ?', ['mitglied-' . $mitgliedId]);

        return false === $id || null === $id ? null : (int) $id;
    }

    /**
     * Whether the folder is the root folder of the member or lies below it (the member may make own subfolders).
     */
    public function isInTree(int $collectionId, int $rootCollectionId): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT c.id FROM me_collections c JOIN me_collections r ON r.id = ? WHERE c.id = ? AND c.lft >= r.lft AND c.rgt <= r.rgt',
            [$rootCollectionId, $collectionId],
            [ParameterType::INTEGER, ParameterType::INTEGER],
        );
    }
}
