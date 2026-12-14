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

namespace WSC\SuluSchaufenster\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\Entity\User;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\InvitationResender;
use WSC\SuluSchaufenster\Service\MemberInvitation;

#[AllowMockObjectsWithoutExpectations]
final class InvitationResenderTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;

    private MemberInvitation&MockObject $invitation;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->invitation = $this->createMock(MemberInvitation::class);
        $this->invitation->method('senderAddress')->willReturn('from@example.com');
    }

    public function testUsersWhoNeverLoggedInGetANewLink(): void
    {
        $first = $this->user('a@example.com');
        $second = $this->user('b@example.com');
        $this->users([$first, $second]);

        $this->invitation->expects(self::exactly(2))->method('prepare')->willReturnOnConsecutiveCalls('link-a', 'link-b');
        $sent = [];
        $this->invitation->expects(self::exactly(2))->method('send')->willReturnCallback(static function (User $user, string $organisation, string $link, string $to) use (&$sent): void {
            $sent[] = [$organisation, $link, $to];
        });
        $this->entityManager->expects(self::once())->method('flush');

        self::assertSame(2, $this->resender()->resend($this->mitglied()));
        self::assertSame([['Blumen', 'link-a', 'a@example.com'], ['Blumen', 'link-b', 'b@example.com']], $sent);
    }

    public function testUsersWithALoginAreSkipped(): void
    {
        $this->users([$this->user('a@example.com', new \DateTime()), $this->user('b@example.com')]);
        $this->invitation->method('prepare')->willReturn('link');
        $this->invitation->expects(self::once())->method('send');

        self::assertSame(1, $this->resender()->resend($this->mitglied()));
    }

    public function testDisabledUsersAreSkipped(): void
    {
        $this->users([$this->user('a@example.com', null, false)]);

        $this->expectException(\InvalidArgumentException::class);
        $this->resender()->resend($this->mitglied());
    }

    public function testNothingIsSentWhenEveryoneHasLoggedIn(): void
    {
        $this->users([$this->user('a@example.com', new \DateTime())]);
        $this->invitation->expects(self::never())->method('send');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('schon angemeldet');
        $this->resender()->resend($this->mitglied());
    }

    public function testMemberWithoutProvisioningIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resender()->resend($this->mitglied(null));
    }

    public function testNoSenderMeansNoMail(): void
    {
        $invitation = $this->createMock(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn('');
        $invitation->expects(self::never())->method('send');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Absenderadresse');
        (new InvitationResender($this->entityManager, $invitation))->resend($this->mitglied());
    }

    private function resender(): InvitationResender
    {
        return new InvitationResender($this->entityManager, $this->invitation);
    }

    private function mitglied(?int $roleId = 10): Mitglied
    {
        $account = new Account();
        $account->setName('Blumen');
        $mitglied = new Mitglied($account);
        $mitglied->setRoleId($roleId);

        return $mitglied;
    }

    private function user(string $email, ?\DateTime $lastLogin = null, bool $enabled = true): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setEnabled($enabled);
        $user->setLastLogin($lastLogin);

        return $user;
    }

    /**
     * @param list<User> $users
     */
    private function users(array $users): void
    {
        $query = $this->createStub(Query::class);
        $query->method('setParameter')->willReturnSelf();
        $query->method('getResult')->willReturn($users);
        $this->entityManager->method('createQuery')->willReturn($query);
    }
}
