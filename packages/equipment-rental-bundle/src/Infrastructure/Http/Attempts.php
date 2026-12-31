<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Closure;
use Doctrine\DBAL\Exception\RetryableException;
use Phil\EquipmentRental\Exception\RentalException;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRentalBundle\Infrastructure\Translation\RefusalMessages;
use Phil\Money\Exception\MoneyException;
use Phil\Reservation\Exception\ReservationException;
use Phil\Stockroom\Exception\StockroomException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tries what a form asks for, and writes a refusal on the form in the language of the person: the messages of the
 * exceptions are for the logs, in English.
 */
final readonly class Attempts
{
    public function __construct(
        private TranslatorInterface $translator,
        private RefusalMessages $refusals,
    ) {
    }

    /**
     * @param FormInterface<covariant mixed> $form
     * @param string                         $gesture the end of the key of its error, such as "hand_over"
     * @param Closure(): void                $work
     *
     * @return bool whether it was done; the form has its errors otherwise
     */
    public function run(FormInterface $form, string $gesture, Closure $work): bool
    {
        try {
            $work();

            return true;
        } catch (RentalRefused $refused) {
            foreach ($this->refusals->of($refused->decision) as $message) {
                $form->addError(new FormError($message));
            }
        } catch (RentalException) {
            $this->refuse($form, $gesture);
        } catch (StockroomException) {
            $this->refuse($form, 'stock');
        } catch (ReservationException) {
            $this->refuse($form, 'span');
        } catch (MoneyException) {
            $this->refuse($form, 'money');
        } catch (RetryableException) {
            // Two people at the same piece: nothing was kept, and the same gesture may pass now.
            $this->refuse($form, 'retry');
        }

        return false;
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function refuse(FormInterface $form, string $error): void
    {
        $form->addError(new FormError($this->translator->trans('error.'.$error, [], 'phil_equipment_rental')));
    }
}
