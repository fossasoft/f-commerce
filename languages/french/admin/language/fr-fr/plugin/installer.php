<?php
// En-tête
$_['heading_title']          = 'Installateur d\'extensions';

// Texte
$_['text_upload']            = 'Succès: l\'extension a été téléchargée!';
$_['text_success']           = 'Succès: Vous avez modifié les extensions!';
$_['text_progress']          = 'Progression de l\'installation';
$_['text_installed']         = 'Extensions installées';
$_['text_info']              = 'Information sur les extensions';
$_['text_install']           = 'Installation des fichiers à partir de %s envers %s de %s';

// Colonne
$_['column_image']           = 'Image';
$_['column_name']            = 'Nom de l\'extension';
$_['column_version']         = 'Version';
$_['column_date_added']      = 'Date d\'ajout';
$_['column_action']          = 'Action';

// Entrée
$_['entry_progress']         = 'Progression';
$_['entry_name']             = 'Nom de l\'extension';
$_['entry_description']      = 'Description';
$_['entry_code']             = 'Code';

// Erreur
$_['error_permission']       = 'Attention: Vous n\'avez pas la permission de modifier les extensions!';
$_['error_install']          = 'Attention: Impossible de trouver install.json!';
$_['error_default']          = 'l\'extension par défaut ne peut pas être désinstallée ou supprimée!';
$_['error_extension']        = 'l\'extension installée est introuvable!';
$_['error_installed']        = 'Extension déjà installée!';
$_['error_uninstall']        = 'Il y a %s extensions qui doivent être désinstallées avant que cette extension puisse être supprimée en toute sécurité!';
$_['error_name']             = 'Le nom doit comporter entre 3 et 128 caractères!';
$_['error_version']          = 'La version doit comporter entre 3 et 128 caractères!';
$_['error_author']           = 'l\'auteur doit comporter entre 3 et 128 caractères!';
$_['error_filename']         = 'Le nom du fichier doit comporter entre 3 et 128 caractères!';
$_['error_file']             = 'Le fichier d\'installation %s est introuvable!';
$_['error_file_exists']      = 'Le fichier existe déjà!';
$_['error_file_type']        = 'Type de fichier invalide!';
$_['error_directory']        = 'Le répertoire d\'installation %s est introuvable!';
$_['error_directory_exists'] = 'Le chemin %s existe déjà!';
$_['error_unzip']            = 'Impossible d\'ouvrir le fichier .zip!';
$_['error_upload']           = 'Le fichier n\'a pu être téléchargé!';
$_['error_unknown']          = 'Une erreur inconnue s’est produite!';

// Zip erreur
$_['zip_error_exists']       = 'Le fichier existe déjà!';
$_['zip_error_incons']       = 'Archive zip incohérente!';
$_['zip_error_inval']        = 'Argument invalide!';
$_['zip_error_memory']       = 'Échec de l’allocation de mémoire!';
$_['zip_error_noent']        = 'Aucun fichier trouvé!';
$_['zip_error_nozip']        = 'Ce n’est pas une archive zip!';
$_['zip_error_open']         = 'Impossible d’ouvrir le fichier!';
$_['zip_error_read']         = 'Erreur de lecture!';
$_['zip_error_seek']         = 'Erreur de positionnement!';

// Updates
$_['column_updates'] = 'Mises à jour';
$_['text_core_updates'] = 'Mis à jour avec f-commerce';
$_['button_check_update'] = 'Vérifier';
$_['text_set_source'] = 'Définir la source des mises à jour';
$_['entry_source'] = 'Source des mises à jour';
$_['help_source'] = 'github:propriétaire/dépôt pour les versions GitHub, ou l\'adresse https d\'un fichier JSON avec version, download et sha256. Vide : mise à jour en envoyant un paquet plus récent.';
$_['text_updated'] = 'Succès : l\'extension est mise à jour en version %s. Ses paramètres sont conservés.';
$_['text_refresh'] = 'Actualisez Extensions > Modifications pour appliquer ses changements.';
$_['error_curl'] = 'La vérification des mises à jour nécessite l\'extension PHP curl.';
$_['error_no_source'] = 'Cette extension n\'a pas de source de mises à jour.';
$_['text_update_available'] = 'La version %s est disponible.';
$_['error_no_checksum'] = 'Elle n\'a pas de somme SHA-256 : impossible de l\'installer d\'ici.';
$_['text_update_none'] = 'À jour (%s).';
$_['error_source'] = 'Utilisez github:propriétaire/dépôt ou une adresse https.';
$_['text_source_saved'] = 'Succès : la source des mises à jour est enregistrée.';
$_['text_release_notes'] = 'Notes de version';
$_['button_update_extension'] = 'Mettre à jour vers';
$_['text_update_confirm'] = 'Mettre à jour cette extension ? Ses fichiers sont d\'abord sauvegardés et ses paramètres conservés.';

$_['text_github'] = 'Paquet téléchargé et vérifié. Installation des fichiers…';
$_['error_github_url'] = 'Utilisez l’URL d’un dépôt ou d’une version GitHub.';
$_['error_github_release'] = 'Cette version GitHub n\'a pas pu être lue.';
$_['error_github_asset'] = 'La version n\'a pas de fichier .fcmod.zip correspondant. Si le dépôt publie plusieurs paquets, collez l\'URL de téléchargement du paquet.';
$_['error_github_checksum'] = 'La version n\'a pas de somme SHA-256 : impossible de l\'installer d\'ici.';
$_['error_github_size'] = 'Le téléchargement dépasse la taille autorisée par cette boutique.';
$_['error_github_identity'] = 'Le nom du paquet ne correspond pas à son install.json.';
$_['error_github_unsafe'] = 'Le téléchargement contient un chemin non sûr.';
$_['error_github_private'] = 'GitHub ne trouve pas ce dépôt, ou il n’a pas de version publiée. Si le dépôt est privé, connectez d’abord GitHub.';
$_['error_github_no_access'] = 'Le compte GitHub connecté ne trouve pas ce dépôt, ou il n’a pas de version publiée. Vérifiez que la connexion peut lire ce dépôt.';
$_['error_github_ended'] = 'GitHub n’accepte plus la connexion. Vérifiez-la sous Dépôts privés.';
$_['error_github_limit'] = 'GitHub n’accepte plus de requêtes de ce serveur pour le moment. Réessayez dans une heure ou connectez GitHub.';
