<?php

namespace App\Tests\Integration;

use App\Command\PostDeployCommand;
use App\Kernel;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;

/**
 * The full run (migrations, seed, cache:clear in sub-processes) was rehearsed on a simulated
 * SuperHosting layout; here we check the cron behaviour that must hold every 5 minutes.
 */
final class PostDeployCommandTest extends KernelTestCase
{
    public function testWithoutFlagItDoesNothingAndStaysSilent(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(PostDeployCommand::class);
        $command->setApplication(new Application(self::$kernel));

        $log = self::getContainer()->getParameter('kernel.logs_dir').'/post-deploy.log';
        (new Filesystem())->remove([$command->flagPath(), $log]);

        $tester = new CommandTester($command);
        $tester->execute([], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', trim($tester->getDisplay()), 'cron mails any output — there must be none');
        self::assertFileDoesNotExist($log);
    }

    public function testFlagLivesInVarOfTheProject(): void
    {
        self::bootKernel();
        $command = self::getContainer()->get(PostDeployCommand::class);

        // GitHub Actions uploads the flag to <project>/var/deploy.flag
        self::assertSame(self::getContainer()->getParameter('kernel.project_dir').'/var/deploy.flag', $command->flagPath());
    }

    public function testEveryDeployHasACacheFolderOfItsOwn(): void
    {
        $project = sys_get_temp_dir().'/zanimalnik-build-'.bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $kernel = static fn () => new class('prod', false, $project) extends Kernel {
            public function __construct(string $environment, bool $debug, private readonly string $project)
            {
                parent::__construct($environment, $debug);
            }

            public function getProjectDir(): string
            {
                return $this->project;
            }
        };

        try {
            // no build id (locally, in tests): the usual folder
            self::assertSame($project.'/var/cache/prod', $kernel()->getCacheDir());

            $fs->dumpFile($project.'/'.Kernel::BUILD_ID_FILE, "e1e73d9c0ffe1234567890abcdef1234567890ab\n");
            self::assertSame($project.'/var/cache/prod_e1e73d9c0ffe', $kernel()->getCacheDir());

            // anything that is not a commit hash never becomes part of a path
            $fs->dumpFile($project.'/'.Kernel::BUILD_ID_FILE, '../../public_html');
            self::assertSame($project.'/var/cache/prod', $kernel()->getCacheDir());
        } finally {
            $fs->remove($project);
        }
    }

    public function testCachesOfEarlierDeploysAreRemoved(): void
    {
        self::bootKernel();
        $tmp = sys_get_temp_dir().'/zanimalnik-caches-'.bin2hex(random_bytes(4));
        $fs = new Filesystem();
        foreach (['prod', 'prod_aaaaaaa11111', 'prod_bbbbbbb22222', 'dev', 'prod_notes', 'production'] as $dir) {
            $fs->dumpFile($tmp.'/cache/'.$dir.'/file', 'x');
        }

        try {
            $command = new PostDeployCommand($tmp, $tmp.'/log', $tmp.'/cache/prod_bbbbbbb22222', 'prod', self::getContainer()->get(LockFactory::class), new NullLogger());

            $removed = $command->removeOldCaches();
            sort($removed);
            self::assertSame(['prod', 'prod_aaaaaaa11111'], $removed);

            // the cache in use and everything that is not a cache of this environment stay
            foreach (['prod_bbbbbbb22222', 'dev', 'prod_notes', 'production'] as $dir) {
                self::assertDirectoryExists($tmp.'/cache/'.$dir);
            }
            self::assertStringContainsString('Изтрит стар кеш:', (string) file_get_contents($tmp.'/log/post-deploy.log'));
        } finally {
            $fs->remove($tmp);
        }
    }
}
