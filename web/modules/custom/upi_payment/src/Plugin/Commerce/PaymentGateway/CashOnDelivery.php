<?php

namespace Drupal\upi_payment\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\Manual;
use Drupal\Core\Form\FormStateInterface;

/**
 * Provides the Cash on Delivery payment gateway.
 *
 * @CommercePaymentGateway(
 *   id = "cash_on_delivery",
 *   label = "Cash on Delivery (COD)",
 *   display_label = "Cash on Delivery",
 *   modes = {
 *     "n/a" = @Translation("N/A"),
 *   },
 *   forms = {
 *     "add-payment" = "Drupal\commerce_payment\PluginForm\ManualPaymentAddForm",
 *     "receive-payment" = "Drupal\commerce_payment\PluginForm\PaymentReceiveForm",
 *   },
 *   payment_type = "payment_manual",
 *   requires_billing_information = FALSE,
 * )
 */
class CashOnDelivery extends Manual {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $form['instructions']['#description'] = $this->t('Instructions shown to the customer when they select Cash on Delivery.');
    return $form;
  }

}
