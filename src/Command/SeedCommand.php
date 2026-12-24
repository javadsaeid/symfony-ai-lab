<?php

namespace App\Command;

use App\Entity\Activity;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Deal;
use App\Entity\DealStageChange;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * STEP 5 LESSON — seeding a database from PHP.
 *
 * Usage:  docker compose exec app php bin/console crm:seed
 *
 * Doctrine's UnitOfWork: we create plain objects, hand them to the
 * EntityManager, and ONE flush() turns them into INSERT statements —
 * all inside a single transaction.
 */
#[AsCommand(
    name: 'crm:seed',
    description: 'Fill the CRM with demo companies, contacts, deals and activities.',
)]
class SeedCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Idempotency: don't duplicate data if run twice.
        if ($this->em->getRepository(Company::class)->count([]) > 0) {
            $io->success('CRM already has data — nothing to do.');

            return Command::SUCCESS;
        }

        $io->title('Seeding demo CRM data');

        // ---------- 1. Companies ----------
        $acme = (new Company())->setName('Acme Manufacturing')->setIndustry('Manufacturing')->setWebsite('https://acme.example');
        $globex = (new Company())->setName('Globex Logistics')->setIndustry('Logistics')->setWebsite('https://globex.example');
        $initech = (new Company())->setName('Initech Software')->setIndustry('Software');
        $umbrella = (new Company())->setName('Umbrella Retail')->setIndustry('Retail');

        // ---------- 2. Contacts (each belongs to a company) ----------
        $maria = (new Contact())->setFirstName('Maria')->setLastName('Schmidt')->setEmail('maria@acme.example')->setPhone('+49 30 1234567')->setCompany($acme);
        $tom = (new Contact())->setFirstName('Tom')->setLastName('Baker')->setEmail('tom@acme.example')->setCompany($acme);
        $lena = (new Contact())->setFirstName('Lena')->setLastName('Ortiz')->setEmail('lena@globex.example')->setPhone('+34 91 5550100')->setCompany($globex);
        $ken = (new Contact())->setFirstName('Ken')->setLastName('Adams')->setEmail('ken@initech.example')->setCompany($initech);
        $sara = (new Contact())->setFirstName('Sara')->setLastName('Nilsson')->setEmail('sara@umbrella.example')->setCompany($umbrella);

        // ---------- 3. Deals (money + pipeline stage) ----------
        // Dates are relative to "today" so the demo never goes stale:
        // open deals close in the future, won/lost deals closed recently.
        $today = new \DateTimeImmutable('today');
        $deals = [
            (new Deal())->setTitle('Factory automation rollout')->setValue('48000.00')->setStage('proposal')
                ->setExpectedCloseDate($today->modify('+30 days'))->setCompany($acme)->setContact($maria),
            (new Deal())->setTitle('Spare parts subscription')->setValue('7500.00')->setStage('qualified')
                ->setExpectedCloseDate($today->modify('+45 days'))->setCompany($acme)->setContact($tom),
            (new Deal())->setTitle('Fleet tracking pilot')->setValue('22000.00')->setStage('lead')
                ->setCompany($globex)->setContact($lena),
            (new Deal())->setTitle('CRM license renewal')->setValue('15600.00')->setStage('won')
                ->setExpectedCloseDate($today->modify('-30 days'))->setCompany($initech)->setContact($ken),
            (new Deal())->setTitle('Warehouse displays')->setValue('4300.00')->setStage('lost')
                ->setCompany($umbrella)->setContact($sara),
        ];

        // ---------- 4. Activities (free-text notes → future AI input) ----------
        $activities = [
            (new Activity())->setType('call')->setSubject('Pricing discussion')
                ->setBody('Maria confirmed the budget for Q1. Wants a 10% discount for a 24-month contract. Decision meeting with their CFO next week.')
                ->setHappenedAt($today->modify('-14 days')->setTime(10, 30))->setContact($maria),
            (new Activity())->setType('email')->setSubject('Sent proposal v2')
                ->setBody('Resent the proposal with the reduced maintenance tier attached. She asked for an ROI calculation for the automation line.')
                ->setHappenedAt($today->modify('-10 days')->setTime(16, 5))->setContact($maria),
            (new Activity())->setType('meeting')->setSubject('On-site visit')
                ->setBody('Tour of the assembly hall. Tom is worried about downtime during installation — needs a phased rollout plan.')
                ->setHappenedAt($today->modify('-16 days')->setTime(9, 0))->setContact($tom),
            (new Activity())->setType('call')->setSubject('Discovery call')
                ->setBody('Lena manages 40 vehicles. Main pain: no real-time location, fuel fraud. Competitor quote mentioned — must differentiate on reports.')
                ->setHappenedAt($today->modify('-12 days')->setTime(14, 0))->setContact($lena),
            (new Activity())->setType('note')->setSubject('Renewal already signed')
                ->setBody('Ken signed the renewal for another year. Upsell opportunity: analytics add-on in Q2.')
                ->setHappenedAt($today->modify('-26 days')->setTime(11, 20))->setContact($ken),
            (new Activity())->setType('email')->setSubject('Lost to incumbent')
                ->setBody('Sara chose to stay with their current supplier on price. Revisit in 6 months when the contract ends.')
                ->setHappenedAt($today->modify('-34 days')->setTime(8, 45))->setContact($sara),
        ];

        // Each seeded deal opens its stage log with a creation entry.
        foreach ($deals as $deal) {
            $deal->addStageChange(
                (new DealStageChange())
                    ->setFromStage(null)
                    ->setToStage($deal->getStage())
                    ->setSource('seed'),
            );
        }

        // One flush() → Doctrine diffs the state and issues the INSERTs.
        foreach ([$acme, $globex, $initech, $umbrella] as $o) { $this->em->persist($o); }
        foreach ([$maria, $tom, $lena, $ken, $sara] as $o) { $this->em->persist($o); }
        foreach ($deals as $o) { $this->em->persist($o); }
        foreach ($activities as $o) { $this->em->persist($o); }
        $this->em->flush();

        $io->success(sprintf(
            'Seeded %d companies, %d contacts, %d deals, %d activities.',
            4, 5, count($deals), count($activities),
        ));

        return Command::SUCCESS;
    }
}
