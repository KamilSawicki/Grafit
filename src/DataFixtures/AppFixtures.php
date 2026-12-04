<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Enum\SystemConfigKey;
use App\Service\SystemConfigStore;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly SystemConfigStore $config,
    ) {}

    public function load(ObjectManager $manager): void
    {
        $user = new User()
            ->setLogin('admin')
            ->setName('Administrator')
            ->setRoles(['ROLE_USER', 'ROLE_ADMIN'])
            ->setPassword('$2y$13$6Cg5ys8YVPYXWvbZ.Em2jumJSSyMe/FNTIzacTL.SzujDYWyig11y'); //admin
        $manager->persist($user);

        $manager->flush();

        $this->config->set(SystemConfigKey::SystemCss, <<<'CSS'
            .note { font-family: 'IBM Plex Serif', Georgia, serif; font-size: 16px; line-height: 1.7; color: var(--note-text); }
            h1 { font-family: 'IBM Plex Sans', sans-serif; font-size: 30px; line-height: 1.2; margin: 0 0 16px; }
            h2 { font-family: 'IBM Plex Sans', sans-serif; font-size: 20px; margin: 28px 0 8px; }
            p { margin: 0 0 14px; }
            code { font-family: 'IBM Plex Mono', monospace; font-size: 0.86em; background: var(--note-code-bg); padding: 1px 5px; border-radius: 3px; }
            pre { background: var(--note-code-bg); padding: 12px 14px; border-radius: 6px; overflow: auto; }
            blockquote { margin: 0 0 14px; padding-left: 14px; border-left: 3px solid var(--note-border); color: var(--note-muted); }
            a { color: var(--note-link); }
            ul, ol { margin: 0 0 14px; padding-left: 22px; }
            li { margin: 2px 0; }
            table { width: 100%; margin: 0 0 14px; border-collapse: collapse; font-size: 0.94em; }
            th, td { padding: 6px 10px; border: 1px solid var(--note-border); text-align: left; vertical-align: top; }
            th { font-family: 'IBM Plex Sans', sans-serif; font-weight: 600; background: var(--note-code-bg); }
            tbody tr:nth-child(even) td { background: var(--note-row-alt); }
            CSS);
    }
}
