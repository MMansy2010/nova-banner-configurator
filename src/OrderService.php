<?php
/**
 * NOVA Banner Configurator - Order Submission Service
 *
 * Coordinates customer validation, server-side PricingEngine calculation,
 * optional secure artwork upload, and atomic OrderRepository persistence.
 */

declare(strict_types=1);

require_once __DIR__ . '/ValidationException.php';
require_once __DIR__ . '/PricingEngine.php';
require_once __DIR__ . '/FileUploader.php';
require_once __DIR__ . '/Repositories/OrderRepository.php';

class OrderService
{
    private PricingEngine $pricingEngine;
    private FileUploader $fileUploader;
    private OrderRepository $orderRepo;

    public function __construct(
        PricingEngine $pricingEngine,
        FileUploader $fileUploader,
        OrderRepository $orderRepo
    ) {
        $this->pricingEngine = $pricingEngine;
        $this->fileUploader = $fileUploader;
        $this->orderRepo = $orderRepo;
    }

    /**
     * Validates customer + banner configuration, processes optional artwork,
     * and creates the order atomically.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $artworkFile Entry from $_FILES['artwork'] or null
     * @param callable|null             $fileMover   Optional mover for testing
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function submitOrder(array $input, ?array $artworkFile = null, ?callable $fileMover = null): array
    {
        $customerErrors = [];
        $customer = $this->validateCustomer($input, $customerErrors);

        $uploadedFileMeta = null;

        try {
            return $this->orderRepo->runInTransaction(function () use ($input, $customer, $customerErrors, $artworkFile, $fileMover, &$uploadedFileMeta): array {
                $quoteErrors = [];
                $quote = null;
                try {
                    $quote = $this->pricingEngine->calculate($input);
                } catch (ValidationException $e) {
                    $quoteErrors = $e->getErrors();
                }

                $allErrors = array_merge($customerErrors, $quoteErrors);
                if ($allErrors !== []) {
                    throw new ValidationException('Validation failed.', $allErrors);
                }

                if ($artworkFile !== null && (int) ($artworkFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploadedFileMeta = $this->fileUploader->upload($artworkFile, $fileMover);
                }

                /** @var array<string, mixed> $quote */
                return $this->orderRepo->createOrder($customer, $quote, $uploadedFileMeta);
            });
        } catch (Throwable $e) {
            if ($uploadedFileMeta !== null) {
                $this->fileUploader->deleteStoredFile((string) $uploadedFileMeta['storage_path']);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function validateCustomer(array $input, array &$errors): array
    {
        $name = trim((string) ($input['customer_name'] ?? ''));
        $email = trim((string) ($input['customer_email'] ?? ''));
        $phone = trim((string) ($input['customer_phone'] ?? ''));
        $notesRaw = isset($input['notes']) ? trim((string) $input['notes']) : '';

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['customer_name'] = 'Full name must be between 2 and 150 characters.';
        }

        if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['customer_email'] = 'Please enter a valid email address.';
        }

        if ($phone === '' || mb_strlen($phone) < 7 || mb_strlen($phone) > 40 || !preg_match('/^[0-9+\-\s().]{7,40}$/', $phone)) {
            $errors['customer_phone'] = 'Please enter a valid phone number (7–40 characters).';
        }

        if (mb_strlen($notesRaw) > 2000) {
            $errors['notes'] = 'Order notes must not exceed 2000 characters.';
        }

        return [
            'customer_name'  => $name,
            'customer_email' => $email,
            'customer_phone' => $phone,
            'notes'          => $notesRaw !== '' ? $notesRaw : null,
        ];
    }
}
