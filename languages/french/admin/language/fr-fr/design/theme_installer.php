<?php
// Heading
$_['heading_title']          = 'Thèmes';

// Text
$_['text_intro']             = 'Un thème change l’apparence de votre boutique. Ajoutez un thème depuis GitHub ou envoyez son paquet (.fcmod.zip), puis choisissez-le pour une boutique. Les couleurs, les coins et les polices de chaque thème se règlent dans le Créateur de thème.';
$_['text_upload']            = 'Envoyer un thème';
$_['text_docs']              = 'Créer un thème';
$_['text_customize']         = 'Personnaliser';
$_['text_settings']          = 'Réglages';
$_['text_remove']            = 'Supprimer';
$_['text_use']               = 'Utiliser dans %s';
$_['text_use_store']         = 'Utiliser ce thème';
$_['text_active']            = 'Utilisé';
$_['text_active_in']         = 'Utilisé dans : %s';
$_['text_builtin']           = 'Intégré';
$_['text_by']                = 'par %s';
$_['text_templates']         = 'Modèles propres : %s';
$_['text_no_templates']      = 'Modèles par défaut';
$_['text_stylesheet']        = 'Feuille de style propre';
$_['text_preview']           = 'Voir la boutique';
$_['text_installed']         = 'Succès : %s est installé. Choisissez-le pour une boutique pour l’utiliser.';
$_['text_updated']           = 'Succès : le thème est mis à jour en version %s.';
$_['text_activated']         = 'Succès : la boutique utilise maintenant ce thème.';
$_['text_removed']           = 'Succès : le thème est supprimé.';
$_['text_confirm_remove']    = 'Supprimer ce thème et ses fichiers ?';
$_['text_uploading']         = 'Envoi...';

// Error
$_['error_permission']       = 'Attention : vous n’avez pas la permission de changer les thèmes !';
$_['error_upload']           = 'Le fichier n’a pas pu être envoyé.';
$_['error_upload_size']      = 'Le fichier dépasse les %s acceptés par le serveur.';
$_['error_file_type']        = 'Choisissez un paquet de thème : un fichier nommé comme my_theme.fcmod.zip, en minuscules, chiffres et _.';
$_['error_unzip']            = 'Le fichier n’est pas un fichier zip.';
$_['error_install']          = 'Le paquet n’a pas de install.json.';
$_['error_path']             = 'Le paquet contient un chemin de fichier dangereux.';
$_['error_not_theme']        = 'Le paquet ne contient aucun thème : il faut admin/controller/theme/&lt;code&gt;.php.';
$_['error_code']             = 'install.json indique que le paquet est %s : nommez le fichier de la même façon.';
$_['error_directory_exists'] = 'Le dossier extension/%s existe déjà. Supprimez-le, ou installez le paquet depuis Extensions > Installateur.';
$_['error_theme']            = 'Ce thème n’est pas installé.';
$_['error_store']            = 'Cette boutique n’existe pas.';
$_['error_builtin']          = 'Le thème intégré ne peut pas être supprimé.';
$_['error_active']           = 'Une boutique utilise ce thème. Choisissez d’abord un autre thème pour elle.';
$_['error_other']            = 'Le paquet contient aussi %s autres extensions installées. Désinstallez-les d’abord, ou supprimez le paquet depuis Extensions > Installateur.';

// GitHub
$_['text_github'] = 'Ajouter depuis GitHub';
$_['text_check'] = 'Rechercher des mises à jour';
$_['text_update'] = 'Mettre à jour en %s';
$_['text_no_updates'] = 'Aucune version plus récente.';
$_['text_release_notes'] = 'Notes de version';
$_['text_confirm_update'] = 'Mettre à jour ce thème ? Ses fichiers sont d’abord sauvegardés et ses réglages conservés.';
$_['text_auto_update'] = 'Appliquer automatiquement les nouvelles versions';
$_['entry_github'] = 'URL du dépôt ou de la version';
$_['button_install_theme'] = 'Installer';
$_['help_github'] = 'Le dépôt doit avoir une version publiée avec un fichier .fcmod.zip.';
$_['help_auto_update'] = 'Nécessite la commande planifiée php fc package auto-update sur votre serveur.';
$_['error_github'] = 'Utilisez l’URL d’un dépôt ou d’une version GitHub.';
$_['error_exists'] = 'Ce thème est déjà dans la boutique. Mettez-le à jour sur sa carte, ou voyez Extensions > Installer.';
$_['error_not_theme_github'] = 'Ce paquet ne contient pas de thème. Installez-le depuis Extensions > Installer.';
$_['error_request'] = 'La requête a échoué. Réessayez.';
