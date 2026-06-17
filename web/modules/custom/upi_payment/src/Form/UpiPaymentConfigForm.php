<?php

namespace Drupal\upi_payment\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure UPI payment settings for this site.
 */
class UpiPaymentConfigForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'upi_payment_admin_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'upi_payment.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('upi_payment.settings');

    $form['bank_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Bank Name'),
      '#description' => $this->t('The name of the bank generating the QR code (e.g. HDFC Bank).'),
      '#default_value' => $config->get('bank_name') ?: 'HDFC Bank',
      '#required' => TRUE,
    ];

    $form['bank_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Bank Payment Alert Sender Email'),
      '#description' => $this->t('The exact email address from which your bank sends payment alerts (e.g. alerts@hdfcbank.bank.in).'),
      '#default_value' => $config->get('bank_email') ?: 'alerts@hdfcbank.bank.in',
      '#required' => TRUE,
    ];

    $form['payment_keyword'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Payment Success Prefix'),
      '#description' => $this->t('The string immediately preceding the amount in the email body (e.g. "Rs."). Do not include spaces.'),
      '#default_value' => $config->get('payment_keyword') ?: 'Rs.',
      '#required' => TRUE,
    ];

    $form['cod_advance_amount'] = [
      '#type' => 'number',
      '#step' => '0.01',
      '#title' => $this->t('COD Advance Payment Amount (₹)'),
      '#description' => $this->t('If the customer selects Cash on Delivery, this is the exact partial amount they must pay via the UPI QR Code/Deep Link to verify their intent and successfully place the order.'),
      '#default_value' => $config->get('cod_advance_amount') ?: 200,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('upi_payment.settings')
      ->set('bank_name', $form_state->getValue('bank_name'))
      ->set('bank_email', $form_state->getValue('bank_email'))
      ->set('payment_keyword', $form_state->getValue('payment_keyword'))
      ->set('cod_advance_amount', $form_state->getValue('cod_advance_amount'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
