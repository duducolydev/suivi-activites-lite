<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Dépannage : pose un mot de passe sur un compte depuis la ligne de commande.
 *
 * Sans elle, un gestionnaire qui oublie son mot de passe est enfermé dehors —
 * la réinitialisation passe par la page Agents, qui exige d'être connecté.
 */
#[AsCommand(
    name: 'app:mot-de-passe',
    description: 'Change le mot de passe d\'un compte (dépannage en ligne de commande)',
)]
final class MotDePasseCommand extends Command
{
    public function __construct(
        private readonly UserRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse du compte')
            ->addArgument('motdepasse', InputArgument::OPTIONAL, 'Nouveau mot de passe')
            ->addOption(
                'forcer-changement',
                null,
                InputOption::VALUE_NONE,
                'Exiger un changement à la prochaine connexion',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');

        $utilisateur = $this->utilisateurs->findOneByEmail($email);

        if (null === $utilisateur) {
            $io->error(\sprintf('Aucun compte avec l\'adresse « %s ».', $email));

            $proches = array_filter(
                $this->utilisateurs->findAll(),
                static fn ($u): bool => str_contains($u->getEmail(), explode('@', $email)[0]),
            );

            if ([] !== $proches) {
                $io->writeln('Peut-être cherchiez-vous :');
                $io->listing(array_map(static fn ($u): string => $u->getEmail(), $proches));
            }

            return Command::FAILURE;
        }

        $motDePasse = (string) ($input->getArgument('motdepasse') ?? '');

        if ('' === $motDePasse) {
            $motDePasse = (string) $io->askHidden('Nouveau mot de passe');
        }

        if (mb_strlen($motDePasse) < 10) {
            $io->error('Le mot de passe doit faire au moins 10 caractères.');

            return Command::FAILURE;
        }

        $utilisateur
            ->setPassword($this->hasher->hashPassword($utilisateur, $motDePasse))
            ->setMustChangePassword((bool) $input->getOption('forcer-changement'))
            // Un compte désactivé resterait bloqué malgré le nouveau mot de
            // passe : on le réactive, puisqu'on vient de le dépanner.
            ->setActif(true);

        $this->em->flush();

        $io->success(\sprintf(
            'Mot de passe changé pour %s (%s).%s',
            $utilisateur->getNomComplet(),
            $email,
            $input->getOption('forcer-changement')
                ? ' Un changement sera demandé à la connexion.'
                : '',
        ));

        return Command::SUCCESS;
    }
}
