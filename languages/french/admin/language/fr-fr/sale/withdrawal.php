<?php
// En-tête
$_['heading_title'] = 'Rétractations';

// Texte
$_['text_withdrawal']       = 'Rétractation %s';
$_['text_help']             = 'Clients qui se rétractent d’une commande. Le droit de l’UE leur donne ce droit sans raison à fournir, et vous avez 14 jours pour les rembourser.';
$_['text_off']              = 'Le bouton de rétractation est désactivé dans la boutique.';
$_['text_setting']          = 'Paramètres > Option > Légal';
$_['text_new']              = 'Nouvelles';
$_['text_all_withdrawals']  = 'Toutes';
$_['text_empty_new']        = 'Aucune nouvelle rétractation';
$_['text_empty_all']        = 'Aucune rétractation pour le moment';
$_['text_no_order']         = 'Commande introuvable';
$_['text_all']              = 'Toute la commande';
$_['text_some']             = 'Certains produits';
$_['text_not_mailed_short'] = 'Confirmation pas encore envoyée';
$_['text_statement']        = 'Ce que le client a envoyé';
$_['text_order_written']    = 'Numéro de commande indiqué';
$_['text_confirmation']     = 'Confirmation au client';
$_['text_mailed']           = 'Envoyée le %s';
$_['text_not_mailed']       = 'Pas encore envoyée. La boutique réessaie toutes les heures pendant 14 jours. Vérifiez les réglages e-mail ou écrivez vous-même au client.';
$_['text_refund']           = 'Rembourser avant le';
$_['text_order_date']       = 'Commandé le';
$_['text_order_total']      = 'Total';
$_['text_time']             = 'Dans les délais ?';
$_['text_time_open']        = 'Oui. La commande n’est pas encore terminée.';
$_['text_time_before']      = 'Oui. Envoyée avant la fin de la commande (%s).';
$_['text_time_ok']          = 'Oui. La commande a été terminée le %s, %s jours avant. Les clients ont %s jours.';
$_['text_time_late']        = 'Peut-être pas. La commande a été terminée le %s, %s jours avant. Les clients ont %s jours.';
$_['text_answer']           = 'Votre réponse';
$_['text_status_new']       = 'Nouvelle';
$_['text_status_accepted']  = 'Acceptée';
$_['text_status_done']      = 'Terminée';
$_['text_status_refused']   = 'Non acceptée';
$_['text_order_all']        = 'Le client s’est rétracté de toute la commande le %s (%s).';
$_['text_order_some']       = 'Le client s’est rétracté de certains produits le %s (%s).';
$_['text_success']          = 'Succès : vous avez enregistré la rétractation !';
$_['text_success_mail']     = 'Succès : vous avez enregistré la rétractation et l’e-mail a été envoyé à %s !';

// Colonne
$_['column_number']     = 'Numéro';
$_['column_date_added'] = 'Date';
$_['column_customer']   = 'Client';
$_['column_order']      = 'Commande';
$_['column_products']   = 'Rétractation de';
$_['column_status']     = 'Statut';
$_['column_action']     = 'Action';

// Champ
$_['entry_order_id'] = 'Commande';
$_['entry_comment']  = 'Message au client';
$_['entry_notify']   = 'Envoyer le statut et le message au client par e-mail';

// Aide
$_['help_refund']   = 'Vous pouvez attendre d’avoir reçu les produits ou une preuve de leur envoi.';
$_['help_time']     = 'Les jours comptent à partir du jour où le client a reçu le dernier produit. La boutique sait seulement quand la commande a été terminée.';
$_['help_no_order'] = 'Aucune commande n’a ce numéro et cet e-mail. Demandez au client ou indiquez ci-dessous le bon numéro.';
$_['help_status']   = 'Cela ne modifie pas la commande. Réglez son statut, le stock et le remboursement sur la page de la commande.';
$_['help_order_id'] = 'Le numéro de la commande. Le client voit la rétractation sur la page de cette commande.';
$_['help_comment']  = 'Par exemple où renvoyer les produits et qui paie l’envoi. Le client le voit aussi sur la page de la commande.';

// Bouton
$_['button_open'] = 'Ouvrir';

// Erreur
$_['error_permission'] = 'Attention : vous n’avez pas l’autorisation de modifier les rétractations !';
$_['error_withdrawal'] = 'Attention : cette rétractation n’existe pas !';
$_['error_status']     = 'Choisissez un statut !';
$_['error_comment']    = 'Le message doit contenir au plus 5000 caractères !';
$_['error_order']      = 'Aucune commande n’a ce numéro !';
$_['error_mail']       = 'La rétractation a été enregistrée, mais l’e-mail n’a pas été envoyé. Vérifiez les réglages e-mail.';
