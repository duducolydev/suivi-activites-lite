<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\ApiExceptionSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\ErrorListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiExceptionSubscriberTest extends TestCase
{
    /**
     * Poser une réponse arrête la propagation : si l'abonné passe avant la
     * journalisation de Symfony, une panne ne laisse aucune trace.
     */
    public function testUneErreurInterneEstJournaliseeSansFuiterDansLaReponse(): void
    {
        $journal = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        $repartiteur = new EventDispatcher();
        $repartiteur->addSubscriber(new ApiExceptionSubscriber(false));
        $repartiteur->addSubscriber(new ErrorListener(null, $journal));

        $evenement = new ExceptionEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create('/api/activities'),
            HttpKernelInterface::MAIN_REQUEST,
            new \RuntimeException('base injoignable'),
        );
        $repartiteur->dispatch($evenement, KernelEvents::EXCEPTION);

        self::assertCount(1, $journal->messages);
        self::assertStringContainsString('base injoignable', $journal->messages[0]);
        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $evenement->getResponse()?->getStatusCode());
        self::assertStringNotContainsString('base injoignable', (string) $evenement->getResponse()->getContent());
    }
}
