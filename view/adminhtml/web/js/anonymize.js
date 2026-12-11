/**
 * Lucky_DataRemoval: confirmation + POST for the "Account gegevens verwijderen" button.
 */
define([
    'jquery',
    'Magento_Ui/js/modal/confirm',
    'mage/translate'
], function ($, confirm) {
    'use strict';

    function postForm(url) {
        return $('<form>', {action: url, method: 'POST'}).append($('<input>', {
            name: 'form_key',
            value: window.FORM_KEY,
            type: 'hidden'
        }));
    }

    $(document).on('click', '#lucky-dataremoval-button', function () {
        var button = $(this),
            url = button.data('url'),
            customer = button.data('customer');

        confirm({
            title: $.mage.__('Account gegevens verwijderen'),
            content: '<p>' + $.mage.__('Weet je zeker dat je de gegevens van klant %1 wilt verwijderen?').replace('%1', customer) + '</p>'
                + '<ul style="margin:1em 0 0 1.5em;list-style:disc">'
                + '<li>' + $.mage.__('Het account en het klant-ID blijven bestaan.') + '</li>'
                + '<li>' + $.mage.__('Naam, e-mailadres, geboortedatum, adressen en alle extra klantgegevens worden gewist of vervangen.') + '</li>'
                + '<li>' + $.mage.__('Orders blijven gekoppeld aan het klant-ID; telefoonnummer en e-mailadres worden uit de orders gewist.') + '</li>'
                + '<li>' + $.mage.__('De klant kan niet meer inloggen. Dit kan niet ongedaan worden gemaakt.') + '</li>'
                + '</ul>',
            actions: {
                confirm: function () {
                    postForm(url).appendTo('body').submit();
                }
            },
            buttons: [{
                text: $.mage.__('Annuleren'),
                class: 'action-secondary action-dismiss',
                click: function (event) { this.closeModal(event); }
            }, {
                text: $.mage.__('Ja, gegevens verwijderen'),
                class: 'action-primary action-accept',
                click: function (event) { this.closeModal(event, true); }
            }]
        });

        return false;
    });
});
