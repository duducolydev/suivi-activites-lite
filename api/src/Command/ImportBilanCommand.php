<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ActivityRepository;
use App\Repository\ProjectRepository;
use App\Repository\UserRepository;
use App\Service\Import\ImporteurBilan;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Import initial depuis « Bilan_Activités_DI_13Nov_2026.xlsx » (§12).
 *
 * Relançable : les activités déjà présentes sont laissées intactes.
 * `--fresh` recrée le schéma avant d'importer.
 */
#[AsCommand(
    name: 'app:import:bilan',
    description: 'Importe le bilan des activités DI depuis le classeur Excel de référence',
)]
final class ImportBilanCommand extends Command
{
    public function __construct(
        private readonly ImporteurBilan $importeur,
        private readonly UserRepository $utilisateurs,
        private readonly ProjectRepository $projets,
        private readonly ActivityRepository $activites,
        #[Autowire(env: 'BILAN_XLSX_PATH')]
        private readonly string $cheminClasseurParDefaut,
        #[Autowire(env: 'ANNUAIRE_JSON_PATH')]
        private readonly string $cheminAnnuaireParDefaut,
        #[Autowire(env: 'ADMIN_EMAIL')]
        private readonly string $emailAdmin,
        #[Autowire(env: 'ADMIN_PASSWORD')]
        private readonly string $motDePasseAdmin,
        #[Autowire(env: 'IMPORT_MOT_DE_PASSE_PROVISOIRE')]
        private readonly string $motDePasseProvisoire,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $racineProjet,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('classeur', null, InputOption::VALUE_REQUIRED, 'Chemin du classeur .xlsx')
            ->addOption('annuaire', null, InputOption::VALUE_REQUIRED, 'Chemin du JSON de l\'annuaire')
            ->addOption('fresh', null, InputOption::VALUE_NONE, 'Recrée le schéma avant import (perte de données)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Import du bilan des activités DI');

        $classeur = $this->resoudreChemin((string) ($input->getOption('classeur') ?? '') ?: $this->cheminClasseurParDefaut);
        $annuaire = $this->resoudreChemin((string) ($input->getOption('annuaire') ?? '') ?: $this->cheminAnnuaireParDefaut);

        $io->definitionList(
            ['Classeur' => $classeur],
            ['Annuaire' => $annuaire],
        );

        if ($input->getOption('fresh')) {
            if (!$this->recreerSchema($io)) {
                return Command::FAILURE;
            }
        }

        try {
            $rapport = $this->importeur->importer(
                $classeur,
                $annuaire,
                $this->emailAdmin,
                $this->motDePasseAdmin,
                $this->motDePasseProvisoire,
            );
        } catch (\Throwable $erreur) {
            $io->error($erreur->getMessage());

            return Command::FAILURE;
        }

        $this->afficherRapport($io, $rapport);

        $io->success('Import terminé.');

        return Command::SUCCESS;
    }

    private function afficherRapport(SymfonyStyle $io, \App\Service\Import\RapportImport $rapport): void
    {
        $io->section('Ce qui a été créé');
        $io->table(
            ['Élément', 'Nombre'],
            [
                ['Comptes en base', (string) \count($this->utilisateurs->findAll())],
                ['  dont issus de l\'annuaire JSON', (string) $rapport->compteur('comptes_annuaire')],
                ['  dont gestionnaires', (string) $rapport->compteur('gestionnaires')],
                ['Projets', (string) \count($this->projets->findAll())],
                ['Activités actives (S2)', (string) $this->activites->compterActives()],
                ['Activités archivées (S1)', (string) $this->activites->compterArchivees()],
                ['Activités déjà présentes (ignorées)', (string) $rapport->compteur('activites_deja_presentes')],
            ],
        );

        $io->section('Ce qu\'il faut savoir sur les données');
        $io->table(
            ['Constat', 'Nombre'],
            [
                ['Activités sans échéance', (string) $rapport->compteur('sans_echeance')],
                ['Activités sans responsable', (string) $rapport->compteur('activites_sans_responsable')],
                ['Statuts ramenés à « À renseigner »', (string) $rapport->compteur('statut_a_renseigner')],
                ['Sigles de bureau reportés en observation', (string) $rapport->compteur('unites_reportees')],
                ['Dates illisibles importées à NULL', (string) $rapport->compteur('dates_illisibles')],
                ['Lignes ignorées (bannières, lignes vides)', (string) $rapport->compteur('lignes_ignorees')],
            ],
        );

        $comptesCrees = $rapport->comptesCrees();

        if ([] !== $comptesCrees) {
            $io->section('Comptes hors annuaire — à vérifier');
            $io->table(
                ['Nom', 'Références dans le classeur'],
                array_map(
                    static fn (string $nom, int $nb): array => [$nom, (string) $nb],
                    array_keys($comptesCrees),
                    array_values($comptesCrees),
                ),
            );
        }

        $aConfirmer = $rapport->aConfirmer();

        if ([] !== $aConfirmer) {
            $io->section('Identités à confirmer auprès de la division');
            $io->warning('Ces libellés ne comportent qu\'un seul mot : probablement un prénom tronqué. Le compte existe mais le nom complet reste à confirmer.');
            $io->listing(array_keys($aConfirmer));
        }

        $alertes = $rapport->alertes();

        if ([] !== $alertes) {
            $io->section(\sprintf('Alertes (%d)', \count($alertes)));
            $io->listing($alertes);
        }
    }

    private function recreerSchema(SymfonyStyle $io): bool
    {
        $application = $this->getApplication();

        if (null === $application) {
            $io->error('Application console indisponible.');

            return false;
        }

        foreach ([
            ['doctrine:schema:drop', ['--force' => true, '--full-database' => true]],
            ['doctrine:migrations:migrate', ['version' => 'latest']],
        ] as [$nom, $arguments]) {
            $entree = new ArrayInput($arguments);
            // Indispensable : une sous-commande lancée par run() n'hérite pas
            // du --no-interaction de la commande appelante et resterait bloquée
            // sur sa demande de confirmation.
            $entree->setInteractive(false);

            $code = $application->find($nom)->run($entree, new NullOutput());

            if (Command::SUCCESS !== $code) {
                $io->error(\sprintf('Échec de « %s ».', $nom));

                return false;
            }
        }

        $io->note('Schéma recréé.');

        return true;
    }

    /** Les chemins relatifs sont résolus depuis la racine du projet api/. */
    private function resoudreChemin(string $chemin): string
    {
        if (is_file($chemin)) {
            return realpath($chemin) ?: $chemin;
        }

        $absolu = $this->racineProjet.\DIRECTORY_SEPARATOR.$chemin;

        return realpath($absolu) ?: $absolu;
    }
}
