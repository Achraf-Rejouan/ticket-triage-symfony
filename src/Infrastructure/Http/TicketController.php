<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Ticket\CreateTicket;
use App\Application\Ticket\GetTicket;
use App\Application\Ticket\IdempotencyConflict;
use App\Application\Ticket\ListTickets;
use App\Application\Ticket\TicketFilter;
use App\Domain\Enum\Category;
use App\Domain\Enum\Priority;
use App\Domain\Enum\TicketStatus;
use App\Domain\Exception\InvalidTicket;
use App\Domain\ValueObject\TicketContent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class TicketController
{
    private const int IDEMPOTENCY_KEY_MAX_LENGTH = 255;
    private const int PER_PAGE_DEFAULT = 20;
    private const int PER_PAGE_MAX = 100;

    public function __construct(
        private CreateTicket $createTicket,
        private GetTicket $getTicket,
        private ListTickets $listTickets,
    ) {
    }

    #[Route('/api/tickets', name: 'api_tickets_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $idempotencyKey = $this->idempotencyKey($request);

        if ($idempotencyKey instanceof JsonResponse) {
            return $idempotencyKey;
        }

        $payload = $this->jsonObject($request);

        if ($payload instanceof JsonResponse) {
            return $payload;
        }

        try {
            $content = TicketContent::fromArray($payload);
        } catch (InvalidTicket $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = ($this->createTicket)($content, $idempotencyKey);
        } catch (IdempotencyConflict $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_CONFLICT);
        }

        $response = new JsonResponse(
            [
                'id' => $result->ticket->getId(),
                'status' => $result->ticket->getStatus()->value,
            ],
            $result->replayed ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
        $response->headers->set('Location', '/api/tickets/'.$result->ticket->getId());

        return $response;
    }

    #[Route(
        '/api/tickets/{id}',
        name: 'api_tickets_show',
        methods: ['GET'],
        requirements: ['id' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'],
    )]
    public function show(string $id): JsonResponse
    {
        $ticket = ($this->getTicket)($id);

        if (null === $ticket) {
            return $this->error('Ticket not found.', Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(TicketPresenter::toArray($ticket));
    }

    #[Route('/api/tickets', name: 'api_tickets_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $status = null;
        $rawStatus = $request->query->get('status');

        if (null !== $rawStatus) {
            $status = TicketStatus::tryFrom($rawStatus);

            if (null === $status) {
                return $this->invalidFilter('status', array_column(TicketStatus::cases(), 'value'));
            }
        }

        $category = null;
        $rawCategory = $request->query->get('category');

        if (null !== $rawCategory) {
            $category = Category::tryFrom($rawCategory);

            if (null === $category) {
                return $this->invalidFilter('category', array_column(Category::cases(), 'value'));
            }
        }

        $priority = null;
        $rawPriority = $request->query->get('priority');

        if (null !== $rawPriority) {
            $priority = Priority::tryFrom($rawPriority);

            if (null === $priority) {
                return $this->invalidFilter('priority', array_column(Priority::cases(), 'value'));
            }
        }

        $page = $this->positiveInteger($request->query->get('page'), 1);

        if (null === $page) {
            return $this->error('"page" must be a positive integer.', Response::HTTP_BAD_REQUEST);
        }

        $perPage = $this->positiveInteger($request->query->get('per_page'), self::PER_PAGE_DEFAULT);

        if (null === $perPage || $perPage > self::PER_PAGE_MAX) {
            return $this->error(
                sprintf('"per_page" must be an integer between 1 and %d.', self::PER_PAGE_MAX),
                Response::HTTP_BAD_REQUEST,
            );
        }

        $ticketPage = ($this->listTickets)(new TicketFilter($status, $category, $priority, $page, $perPage));

        return new JsonResponse([
            'items' => array_map(TicketPresenter::toArray(...), $ticketPage->items),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $ticketPage->total,
        ]);
    }

    private function idempotencyKey(Request $request): string|JsonResponse
    {
        $key = $request->headers->get('Idempotency-Key');

        if (null === $key || '' === trim($key)) {
            return $this->error('The Idempotency-Key header is required.', Response::HTTP_BAD_REQUEST);
        }

        $key = trim($key);

        if (mb_strlen($key) > self::IDEMPOTENCY_KEY_MAX_LENGTH) {
            return $this->error(
                sprintf('The Idempotency-Key header must be at most %d characters.', self::IDEMPOTENCY_KEY_MAX_LENGTH),
                Response::HTTP_BAD_REQUEST,
            );
        }

        return $key;
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function jsonObject(Request $request): array|JsonResponse
    {
        try {
            $decoded = json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->error('The request body must be valid JSON.', Response::HTTP_BAD_REQUEST);
        }

        if (!$decoded instanceof \stdClass) {
            return $this->error('The request body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        return get_object_vars($decoded);
    }

    private function positiveInteger(mixed $value, int $default): ?int
    {
        if (null === $value) {
            return $default;
        }

        if (!is_string($value) || 1 !== preg_match('/^[1-9][0-9]*$/', $value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param list<string> $allowed
     */
    private function invalidFilter(string $name, array $allowed): JsonResponse
    {
        return $this->error(
            sprintf('Invalid "%s" filter. Allowed values: %s.', $name, implode(', ', $allowed)),
            Response::HTTP_BAD_REQUEST,
        );
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
