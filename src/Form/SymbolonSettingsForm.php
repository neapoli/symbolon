<?php

namespace Drupal\symbolon\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Impostazioni di Sýmbolon: dati dell'ente, SPID, CIE.
 *
 * I dati dell'ente finiscono nei metadata mandati ad AgID e al Ministero
 * dell'Interno: devono coincidere con quelli dell'adesione.
 */
class SymbolonSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'symbolon_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['symbolon.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Accesso con SPID e CIE attivo'),
      '#description' => $this->t("Finché è spento, i pulsanti SPID e CIE non compaiono e si entra solo con nome utente e password."),
      '#config_target' => 'symbolon.settings:attivo',
    ];

    $form['ente'] = [
      '#type' => 'details',
      '#title' => $this->t("Dati dell'ente"),
      '#description' => $this->t("Gli stessi dichiarati nell'adesione a SPID (AgID) e a CIE (Ministero dell'Interno)."),
      '#open' => TRUE,
    ];
    $form['ente']['nome'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nome della scuola'),
      '#config_target' => 'symbolon.settings:ente.nome',
    ];
    $form['ente']['codice_ipa'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Codice IPA'),
      '#description' => $this->t("Si legge su indicepa.gov.it, ad esempio «istsc_miic8ab00c»."),
      '#size' => 20,
      '#config_target' => 'symbolon.settings:ente.codice_ipa',
    ];
    $form['ente']['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email di contatto'),
      '#config_target' => 'symbolon.settings:ente.email',
    ];
    $form['ente']['telefono'] = [
      '#type' => 'tel',
      '#title' => $this->t('Telefono di contatto'),
      '#description' => $this->t('Con il prefisso internazionale, ad esempio +390612345678.'),
      '#size' => 20,
      '#config_target' => 'symbolon.settings:ente.telefono',
    ];

    $form['spid'] = [
      '#type' => 'details',
      '#title' => $this->t('SPID'),
      '#open' => TRUE,
    ];
    $form['spid']['spid_attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Mostra il pulsante «Entra con SPID»'),
      '#config_target' => 'symbolon.settings:spid.attivo',
    ];
    $form['spid']['livello'] = [
      '#type' => 'select',
      '#title' => $this->t('Livello di sicurezza'),
      '#options' => [
        'SpidL1' => $this->t('Livello 1: solo nome utente e password'),
        'SpidL2' => $this->t('Livello 2: anche un codice temporaneo o l’app (consigliato)'),
        'SpidL3' => $this->t('Livello 3: dispositivo fisico'),
      ],
      '#config_target' => 'symbolon.settings:spid.livello',
    ];

    $form['cie'] = [
      '#type' => 'details',
      '#title' => $this->t('CIE'),
      '#open' => TRUE,
    ];
    $form['cie']['cie_attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Mostra il pulsante «Entra con CIE»'),
      '#config_target' => 'symbolon.settings:cie.attivo',
    ];

    return parent::buildForm($form, $form_state);
  }

}
