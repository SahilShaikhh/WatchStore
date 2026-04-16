<?php

namespace Drupal\upi_payment\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\Manual;
use Drupal\Core\Form\FormStateInterface;

/**
 * Provides the Custom UPI payment gateway.
 *
 * @CommercePaymentGateway(
 *   id = "custom_upi",
 *   label = "UPI Payment",
 *   display_label = "Pay with UPI (GPay, PhonePe, Paytm)",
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
class UpiPayment extends Manual {

  /**
   * {@inheritdoc}
   */
  public function buildPaymentOperations(PaymentInterface $payment) {
    // Return empty operations so it behaves strictly like COD where the user is just instructed.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function createPayment(PaymentInterface $payment, $received = FALSE) {
    // We explicitly DO NOTHING HERE.
    // If we let the Manual gateway create the payment, it immediately redirects
    // the user past the Review screen and straight to Order Complete!
    // We instead handle marking it "paid" in our own UpiVerifyController when AJAX succeeds.
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'upi_id' => '',
      'payee_name' => '',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);

    $form['upi_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Your UPI ID (VPA)'),
      '#description' => $this->t('e.g., yourname@bank or 9876543210@paytm. This will be used in the QR code.'),
      '#default_value' => $this->configuration['upi_id'],
      '#required' => TRUE,
    ];

    $form['payee_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Payee Name'),
      '#description' => $this->t('The exact name registered with this UPI ID.'),
      '#default_value' => $this->configuration['payee_name'],
      '#required' => TRUE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    
    if (!$form_state->getErrors()) {
      $values = $form_state->getValue($form['#parents']);
      $this->configuration['upi_id'] = $values['upi_id'];
      $this->configuration['payee_name'] = $values['payee_name'];
    }
  }

}
