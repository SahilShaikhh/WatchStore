<?php
use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;
$autoloader = require_once 'autoload.php';
$request = Request::createFromGlobals();
$kernel = DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->prepareLegacyRequest($request);

$gateways = \Drupal::entityTypeManager()->getStorage('commerce_payment_gateway')->loadMultiple();
foreach ($gateways as $id => $gateway) {
  echo $gateway->label() . ' -> Plugin ID: ' . $gateway->getPluginId() . "\n";
}
