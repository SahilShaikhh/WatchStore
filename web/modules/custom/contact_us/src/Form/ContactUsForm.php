<?php

namespace Drupal\contact_us\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Provides a simple contact us form that posts to formsubmit.co.
 */
class ContactUsForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'contact_us_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    // Replace the email address below with your own or a global variable.
    // The action must point to FormSubmit's endpoint, not just the email.
    $endpoint = 'https://formsubmit.co/sahilchampp@gmail.com';

    // Set the HTML action attribute; Drupal normally posts to its own handler.
    $form['#action'] = $endpoint;
    $form['#method'] = 'post';

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#required' => TRUE,
    ];

    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#required' => TRUE,
    ];

    // Additional custom fields as requested.
    $form['phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Phone number'),
      '#required' => FALSE,
      '#size' => 20,
      '#attributes' => ['placeholder' => $this->t('Optional')],
    ];

    $form['watch_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Watch Name'),
      '#required' => FALSE,
      '#maxlength' => 128,
    ];

    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message'),
      '#required' => TRUE,
    ];

    // Optionally add hidden fields that formsubmit.co supports.
    // _captcha=false disables their captcha.
    $form['#attached']['html_head'][0] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'input',
        '#attributes' => [
          'type' => 'hidden',
          'name' => '_captcha',
          'value' => 'false',
        ],
      ],
      'formsubmit_captcha',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send message'),
    ];

    // Prevent Drupal from processing the submission locally.
    $form['#submit'][] = '::doNothing';

    return $form;
  }

  /**
   * Dummy submit handler; actual submission handled by external service.
   */
  public function doNothing(array &$form, FormStateInterface $form_state) {
    // Intentionally empty.
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // On Drupal submit (e.g. when JS is disabled) redirect to homepage rather
    // than staying on /contact-us.
    $form_state->setRedirect('<front>');
  }

}
