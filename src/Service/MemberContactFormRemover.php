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
use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\FormBundle\Entity\Form;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Removes the contact form of a member with all entries (the database removes the entries with the form),
 * and what Sulu keeps besides: trash items and the activity log, which names the form.
 */
class MemberContactFormRemover implements MemberDataRemoverInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
    ) {
    }

    public function describe(Mitglied $mitglied): array
    {
        $formId = $mitglied->getFormId();
        if (null === $formId) {
            return [];
        }

        $entries = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM fo_dynamics WHERE formId = ?', [$formId], [ParameterType::INTEGER]);

        return [\sprintf('Kontaktformular mit %d %s', $entries, 1 === $entries ? 'Eintrag' : 'Einträgen')];
    }

    public function remove(Mitglied $mitglied): void
    {
        $formId = $mitglied->getFormId();
        if (null === $formId) {
            return;
        }

        $form = $this->entityManager->find(Form::class, $formId);
        if ($form instanceof Form) {
            $this->entityManager->remove($form);
            $this->entityManager->flush();
        }
        $mitglied->setFormId(null);
        $this->entityManager->flush();

        $this->connection->executeStatement(
            'DELETE FROM tr_trash_item_translations WHERE trashItemId IN (SELECT id FROM tr_trash_items WHERE resourceKey = ? AND resourceId = ?)',
            [Form::RESOURCE_KEY, (string) $formId],
        );
        $this->connection->executeStatement('DELETE FROM tr_trash_items WHERE resourceKey = ? AND resourceId = ?', [Form::RESOURCE_KEY, (string) $formId]);
        if ($this->connection->createSchemaManager()->tablesExist(['ac_activities'])) {
            $this->connection->executeStatement('DELETE FROM ac_activities WHERE resourceKey = ? AND resourceId = ?', [Form::RESOURCE_KEY, (string) $formId]);
        }
    }
}
