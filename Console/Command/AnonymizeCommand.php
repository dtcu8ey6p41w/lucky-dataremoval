<?php
declare(strict_types=1);

namespace Lucky\DataRemoval\Console\Command;

use Lucky\DataRemoval\Model\Anonymizer;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento lucky:dataremoval:anonymize <customer_id> [--force]
 */
class AnonymizeCommand extends Command
{
    public function __construct(
        private readonly Anonymizer $anonymizer,
        private readonly State $state
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('lucky:dataremoval:anonymize')
            ->setDescription('Wist de persoonsgegevens van een klant (account en orders blijven bestaan).')
            ->addArgument('customer_id', InputArgument::REQUIRED, 'Klant-ID')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Geen bevestiging vragen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Magento\Framework\Exception\LocalizedException) {
            // area already set
        }
        $customerId = (int)$input->getArgument('customer_id');
        if ($customerId <= 0) {
            $output->writeln('<error>Geef een geldig klant-ID op.</error>');
            return Command::FAILURE;
        }
        if (!$input->getOption('force')) {
            $helper = $this->getHelper('question');
            $question = new \Symfony\Component\Console\Question\ConfirmationQuestion(
                sprintf('Gegevens van klant #%d onherroepelijk verwijderen? [y/N] ', $customerId),
                false
            );
            if (!$helper->ask($input, $output, $question)) {
                $output->writeln('Geannuleerd.');
                return Command::SUCCESS;
            }
        }
        try {
            $summary = $this->anonymizer->anonymize($customerId, 'cli');
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->writeln(sprintf('<info>Klant #%d geanonimiseerd.</info>', $customerId));
        foreach ($summary as $step => $count) {
            $output->writeln(sprintf('  %-20s %d', $step, $count));
        }
        return Command::SUCCESS;
    }
}
