<?php

/**
 * This file handles the uploading and creation of attachments
 * as well as the auto management of the attachment directories.
 * Note to enhance documentation later:
 * attachment_type = 3 is a thumbnail, etc.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * This file contains code covered by:
 * copyright: 2011 Simple Machines (http://www.simplemachines.org)
 *
 * @version 2.0 Beta 2
 *
 */

use ElkArte\Attachments\AttachmentsDirectory;
use ElkArte\Attachments\TemporaryAttachmentProcess;
use ElkArte\Cache\Cache;
use ElkArte\Errors\Errors;
use ElkArte\Graphics\Image;
use ElkArte\Helper\FileFunctions;
use ElkArte\Helper\TokenHash;
use ElkArte\Http\FsockFetchWebdata;
use ElkArte\Http\UrlValidator;
use ElkArte\Themes\ThemeLoader;

/**
 * Handles the actual saving of attachments to a directory.
 *
 * @deprecated since 2.0, use the TemporaryAttachmentProcess class
 *
 * @return bool
 */
function processAttachments($id_msg = 0)
{
	return (new TemporaryAttachmentProcess())->processAttachments($id_msg);
}

/**
 * Checks if an uploaded file produced any appropriate error code
 *
 * What it does:
 *
 * - Checks for error codes in the error segment of the file array that PHP
 * creates during the file upload.
 *
 * @param int $attachID
 *
 * @return array
 */
function doPHPUploadChecks($attachID)
{
	global $modSettings, $txt;

	$errors = [];

	// Did PHP create any errors during the upload processing of this file?
	if (!empty($_FILES['attachment']['error'][$attachID]))
	{
		switch ($_FILES['attachment']['error'][$attachID])
		{
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				$errors[] = ['file_too_big', [$modSettings['attachmentSizeLimit']]];
				break;
			case UPLOAD_ERR_PARTIAL:
			case UPLOAD_ERR_NO_FILE:
			case UPLOAD_ERR_EXTENSION:
				Errors::instance()->log_error($_FILES['attachment']['name'][$attachID] . ': ' . $txt['php_upload_error_' . $_FILES['attachment']['error'][$attachID]]);
				$errors[] = 'attach_php_error';
				break;
			case UPLOAD_ERR_NO_TMP_DIR:
			case UPLOAD_ERR_CANT_WRITE:
				Errors::instance()->log_error($_FILES['attachment']['name'][$attachID] . ': ' . $txt['php_upload_error_' . $_FILES['attachment']['error'][$attachID]], 'critical');
				$errors[] = 'attach_php_error';
				break;
			default:
				Errors::instance()->log_error($_FILES['attachment']['name'][$attachID] . ': ' . $txt['php_upload_error_' . $_FILES['attachment']['error'][$attachID]]);
				$errors[] = 'attach_php_error';
		}
	}

	return $errors;
}

/**
 * Create an attachment with the given array of parameters.
 *
 * What it does:
 *
 * - Adds any additional or missing parameters to $attachmentOptions.
 * - Renames the temporary file.
 * - Creates a thumbnail if the file is an image and the option is enabled.
 *
 * @param array $attachmentOptions associative array of options
 *
 * @return bool
 */
function createAttachment(&$attachmentOptions)
{
	global $modSettings;

	$db = database();
	$attachmentsDir = new AttachmentsDirectory($modSettings, $db);

	$image = new Image($attachmentOptions['tmp_name']);

	// If this is an image, we need to set a few additional parameters.
	$is_image = $image->isImageLoaded();
	$size = $is_image ? $image->getImageDimensions() : [0, 0, 0];
	list ($attachmentOptions['width'], $attachmentOptions['height']) = $size;
	$attachmentOptions['width'] = max(0, $attachmentOptions['width']);
	$attachmentOptions['height'] = max(0, $attachmentOptions['height']);

	// If it's an image, get the mime type right.
	if ($is_image)
	{
		$attachmentOptions['mime_type'] = getValidMimeImageType($size[2]);

		// Want to correct for phonetographer photos?
		if (!empty($modSettings['attachment_autorotate']))
		{
			$image->autoRotate();
		}
	}

	// Get the hash if no hash has been given yet.
	if (empty($attachmentOptions['file_hash']))
	{
		$attachmentOptions['file_hash'] = getAttachmentFilename($attachmentOptions['name'], 0, null, true);
	}

	// Assuming no-one set the extension, let's take a look at it.
	if (empty($attachmentOptions['fileext']))
	{
		$attachmentOptions['fileext'] = strtolower(strrpos($attachmentOptions['name'], '.') !== false ? substr($attachmentOptions['name'], strrpos($attachmentOptions['name'], '.') + 1) : '');
		if (strlen($attachmentOptions['fileext']) > 8 || '.' . $attachmentOptions['fileext'] === $attachmentOptions['name'])
		{
			$attachmentOptions['fileext'] = '';
		}
	}

	$db->insert('',
		'{db_prefix}attachments',
		[
			'id_folder' => 'int', 'id_msg' => 'int', 'filename' => 'string-255', 'file_hash' => 'string-40', 'fileext' => 'string-8',
			'size' => 'int', 'width' => 'int', 'height' => 'int',
			'mime_type' => 'string-20', 'approved' => 'int',
		],
		[
			(int) $attachmentOptions['id_folder'],
			(int) $attachmentOptions['post'],
			$attachmentOptions['name'],
			$attachmentOptions['file_hash'],
			$attachmentOptions['fileext'],
			(int) $attachmentOptions['size'],
			(empty($attachmentOptions['width']) ? 0 : (int) $attachmentOptions['width']),
			(empty($attachmentOptions['height']) ? 0 : (int) $attachmentOptions['height']),
			(!empty($attachmentOptions['mime_type']) ? $attachmentOptions['mime_type'] : ''),
			(int) $attachmentOptions['approved'],
		],
		['id_attach']
	);
	$attachmentOptions['id'] = $db->insert_id('{db_prefix}attachments');

	// @todo Add an error here maybe?
	if (empty($attachmentOptions['id']))
	{
		return false;
	}

	// Now that we have the attach_id, let's rename this and finish up.
	$attachmentOptions['destination'] = getAttachmentFilename(basename($attachmentOptions['name']), $attachmentOptions['id'], $attachmentOptions['id_folder'], false, $attachmentOptions['file_hash']);
	set_error_handler(static function () { /* ignore errors */ });
	try
	{
		$renamed = rename($attachmentOptions['tmp_name'], $attachmentOptions['destination']);
		if ($renamed === false)
		{
			return false;
		}

		// Provide the image manipulator the new file location
		if ($is_image)
		{
			$image->setFileName($attachmentOptions['destination']);
		}
	}
	catch (\Exception)
	{
		// Rename failed, clean up the temp file and return false
		@unlink($attachmentOptions['tmp_name']);
		return false;
	}
	finally
	{
		restore_error_handler();
	}

	// If it's not approved then add to the approval queue.
	if (!$attachmentOptions['approved'])
	{
		$db->insert('',
			'{db_prefix}approval_queue',
			[
				'id_attach' => 'int', 'id_msg' => 'int',
			],
			[
				$attachmentOptions['id'], (int) $attachmentOptions['post'],
			],
			[]
		);
	}

	if (empty($modSettings['attachmentThumbnails']) || !$is_image || (empty($attachmentOptions['width']) && empty($attachmentOptions['height'])))
	{
		return true;
	}

	// Like thumbnails, do we?
	if (!empty($modSettings['attachmentThumbWidth']) && !empty($modSettings['attachmentThumbHeight'])
		&& ($attachmentOptions['width'] > $modSettings['attachmentThumbWidth'] || $attachmentOptions['height'] > $modSettings['attachmentThumbHeight']))
	{
		$thumb_filename = $attachmentOptions['name'] . '_thumb';
		$thumb_path = $attachmentOptions['destination'] . '_thumb';
		$thumb_image = $image->createThumbnail($modSettings['attachmentThumbWidth'], $modSettings['attachmentThumbHeight'], $thumb_path);
		if ($thumb_image !== false)
		{
			// Figure out how big we actually made it.
			$size = $thumb_image->getImageDimensions();
			list ($thumb_width, $thumb_height) = $size;

			$thumb_mime = getValidMimeImageType($size[2]);
			$thumb_size = $thumb_image->getFilesize();
			$thumb_file_hash = getAttachmentFilename($thumb_filename, 0, null, true);

			// We should check the file size and count here since thumbs are added to the existing totals.
			$attachmentsDir->checkDirSize($thumb_size);
			$current_dir_id = $attachmentsDir->currentDirectoryId();

			// If a new folder has been already created. Gotta move this thumb there then.
			if ($attachmentsDir->isCurrentDirectoryId($attachmentOptions['id_folder']) === false)
			{
				$current_dir = $attachmentsDir->getCurrent();
				$current_dir_id = $attachmentsDir->currentDirectoryId();
				rename($thumb_path, $current_dir . '/' . $thumb_filename);
				$thumb_path = $current_dir . '/' . $thumb_filename;
			}

			// To the database we go!
			$db->insert('',
				'{db_prefix}attachments',
				[
					'id_folder' => 'int', 'id_msg' => 'int', 'attachment_type' => 'int', 'filename' => 'string-255', 'file_hash' => 'string-40', 'fileext' => 'string-8',
					'size' => 'int', 'width' => 'int', 'height' => 'int', 'mime_type' => 'string-20', 'approved' => 'int',
				],
				[
					$current_dir_id, (int) $attachmentOptions['post'], 3, $thumb_filename, $thumb_file_hash, $attachmentOptions['fileext'],
					$thumb_size, $thumb_width, $thumb_height, $thumb_mime, (int) $attachmentOptions['approved'],
				],
				['id_attach']
			);
			$attachmentOptions['thumb'] = $db->insert_id('{db_prefix}attachments');

			if (!empty($attachmentOptions['thumb']))
			{
				$db->query('', '
					UPDATE {db_prefix}attachments
					SET id_thumb = {int:id_thumb}
					WHERE id_attach = {int:id_attach}',
					[
						'id_thumb' => $attachmentOptions['thumb'],
						'id_attach' => $attachmentOptions['id'],
					]
				);

				rename($thumb_path, getAttachmentFilename($thumb_filename, $attachmentOptions['thumb'], $current_dir_id, false, $thumb_file_hash));
			}
		}
	}

	return true;
}

/**
 * Get the specified attachment.
 *
 * What it does:
 *
 * - This includes a check of the topic
 * - It only returns the attachment if it's indeed attached to a message in the topic given as parameter, and
 * query_see_board...
 * - Must return the same array keys as getAvatar() and getAttachmentThumbFromTopic()
 *
 * @param int $id_attach
 * @param int $id_topic
 *
 * @return array
 */
function getAttachmentFromTopic($id_attach, $id_topic)
{
	$db = database();

	// Make sure this attachment is on this board.
	$attachmentData = [];
	$request = $db->fetchQuery('
		SELECT 
			a.id_folder, a.filename, a.file_hash, a.fileext, a.id_attach, a.attachment_type, 
			a.mime_type, a.approved, m.id_member
		FROM {db_prefix}attachments AS a
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg AND m.id_topic = {int:current_topic})
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
		WHERE a.id_attach = {int:attach}
		LIMIT 1',
		[
			'attach' => $id_attach,
			'current_topic' => $id_topic,
		]
	);
	if ($request->num_rows() !== 0)
	{
		$attachmentData = $request->fetch_assoc();
		$attachmentData['id_folder'] = (int) $attachmentData['id_folder'];
		$attachmentData['id_attach'] = (int) $attachmentData['id_attach'];
		$attachmentData['id_member'] = (int) $attachmentData['id_member'];
		$attachmentData['attachment_type'] = (int) $attachmentData['attachment_type'];
	}
	$request->free_result();

	return $attachmentData;
}

/**
 * Get the thumbnail of specified attachment.
 *
 * What it does:
 *
 * - This includes a check of the topic
 * - It only returns the attachment if it's indeed attached to a message in the topic given as parameter, and
 * query_see_board...
 * - Must return the same array keys as getAvatar() & getAttachmentFromTopic
 *
 * @param int $id_attach
 * @param int $id_topic
 *
 * @return array
 */
function getAttachmentThumbFromTopic($id_attach, $id_topic)
{
	$db = database();

	// Make sure this attachment is on this board.
	$request = $db->fetchQuery('
		SELECT 
			th.id_folder, th.filename, th.file_hash, th.fileext, th.id_attach, 
			th.attachment_type, th.mime_type,
			a.id_folder AS attach_id_folder, a.filename AS attach_filename,
			a.file_hash AS attach_file_hash, a.fileext AS attach_fileext,
			a.id_attach AS attach_id_attach, a.attachment_type AS attach_attachment_type,
			a.mime_type AS attach_mime_type,
		 	a.approved, m.id_member
		FROM {db_prefix}attachments AS a
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg AND m.id_topic = {int:current_topic})
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
			LEFT JOIN {db_prefix}attachments AS th ON (th.id_attach = a.id_thumb)
		WHERE a.id_attach = {int:attach}',
		[
			'attach' => $id_attach,
			'current_topic' => $id_topic,
		]
	);
	$attachmentData = [
		'id_folder' => '', 'filename' => '', 'file_hash' => '', 'fileext' => '', 'id_attach' => '',
		'attachment_type' => '', 'mime_type' => '', 'approved' => '', 'id_member' => ''];
	if ($request->num_rows() !== 0)
	{
		$row = $request->fetch_assoc();

		// If there is a hash, then the thumbnail exists
		if (!empty($row['file_hash']))
		{
			$attachmentData = [
				'id_folder' => $row['id_folder'],
				'filename' => $row['filename'],
				'file_hash' => $row['file_hash'],
				'fileext' => $row['fileext'],
				'id_attach' => $row['id_attach'],
				'attachment_type' => $row['attachment_type'],
				'mime_type' => $row['mime_type'],
				'approved' => $row['approved'],
				'id_member' => $row['id_member'],
			];
		}
		// otherwise $modSettings['attachmentThumbnails'] may be (or was) off, so original file
		elseif (getValidMimeImageType($row['attach_mime_type']) !== '')
		{
			$attachmentData = [
				'id_folder' => $row['attach_id_folder'],
				'filename' => $row['attach_filename'],
				'file_hash' => $row['attach_file_hash'],
				'fileext' => $row['attach_fileext'],
				'id_attach' => $row['attach_id_attach'],
				'attachment_type' => $row['attach_attachment_type'],
				'mime_type' => $row['attach_mime_type'],
				'approved' => $row['approved'],
				'id_member' => $row['id_member'],
			];
		}
	}

	return $attachmentData;
}

/**
 * Returns if the given attachment ID is an image file or not
 *
 * What it does:
 *
 * - Given an attachment id, checks that it exists as an attachment
 * - Verifies the message its associated is on a board the user can see
 * - Sets 'is_image' if the attachment is an image file
 * - Returns basic attachment values
 *
 * @param int $id_attach
 *
 * @return array|bool
 */
function isAttachmentImage($id_attach)
{
	$db = database();

	// Make sure this attachment is on this board.
	$attachmentData = [];
	$db->fetchQuery('
		SELECT
			a.filename, a.fileext, a.id_attach, a.attachment_type, a.mime_type, a.approved, 
			a.downloads, a.size, a.width, a.height, m.id_topic, m.id_board
		FROM {db_prefix}attachments as a
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
		WHERE id_attach = {int:attach}
			AND attachment_type = {int:type}
		LIMIT 1',
		[
			'attach' => $id_attach,
			'type' => 0,
		]
	)->fetch_callback(
		function ($row) use (&$attachmentData) {
			$attachmentData = $row;
			$attachmentData['is_image'] = str_starts_with($attachmentData['mime_type'], 'image');
			$attachmentData['size'] = byte_format($attachmentData['size']);
			$attachmentData['is_approved'] = $row['approved'] === '1';
		}
	);

	return !empty($attachmentData) ? $attachmentData : false;
}

/**
 * Increase download counter for id_attach.
 *
 * What it does:
 *
 * - Does not check if it's a thumbnail.
 *
 * @param int $id_attach
 */
function increaseDownloadCounter($id_attach)
{
	$db = database();

	$db->fetchQuery('
		UPDATE {db_prefix}attachments
		SET downloads = downloads + 1
		WHERE id_attach = {int:id_attach}',
		[
			'id_attach' => $id_attach,
		]
	);
}

/**
 * Saves a file and stores it locally for avatar use by id_member.
 *
 * What it does:
 *
 * - Supports input of GIF, JPG, PNG, BMP, WEBP, and WBMP formats
 * - Outputs png, jpg, or webp based on best choice
 * - Uses createThumbnail() to resize to max_width by max_height, and saves the result to a file.
 * - Updates the database info for the member's avatar.
 * - Returns whether the download and resize were successful.
 *
 * @param string $temporary_path the full path to the temporary file
 * @param int $memID member ID
 * @param int $max_width
 * @param int $max_height
 * @return bool whether the download and resize were successful.
 */
function saveAvatar($temporary_path, $memID, $max_width, $max_height)
{
	global $modSettings;

	$db = database();

	// Just making sure there is a non-zero member.
	if (empty($memID))
	{
		return false;
	}

	// Get this party started
	$valid_avatar_extensions = [
		IMAGETYPE_PNG => 'png',
		IMAGETYPE_JPEG => 'jpeg',
		IMAGETYPE_GIF => 'gif',
		IMAGETYPE_WEBP => 'webp'
	];

	$image = new Image($temporary_path);
	if (!$image->isImageLoaded())
	{
		return false;
	}

	$format = $image->getDefaultFormat();
	$ext = $valid_avatar_extensions[$format];
	$tokenizer = new TokenHash();
	$fileName = 'avatar_' . $memID . '_' . $tokenizer->generate_hash(16) . '.' . $ext;

	// Clear out any old attachment
	require_once(SUBSDIR . '/ManageAttachments.subs.php');
	removeAttachments(['id_member' => $memID]);

	$db->insert('',
		'{db_prefix}attachments',
		[
			'id_member' => 'int', 'attachment_type' => 'int', 'filename' => 'string-255',
			'file_hash' => 'string-255', 'fileext' => 'string-8', 'size' => 'int', 'id_folder' => 'int',
		],
		[
			$memID, 1, $fileName, '', $ext, 1, 1,
		],
		['id_attach']
	);
	$attachID = $db->insert_id('{db_prefix}attachments');

	// The destination filename depends on the custom dir for avatars
	$destName = $modSettings['custom_avatar_dir'] . '/' . $fileName;

	// Resize and rotate it.
	if (!empty($modSettings['attachment_autorotate']))
	{
		$image->autoRotate();
	}

	$thumb_image = $image->createThumbnail($max_width, $max_height, $destName, $format, true, 'avatar');
	if ($thumb_image !== false)
	{
		list ($width, $height) = $thumb_image->getImageDimensions();
		$mime_type = $thumb_image->getMimeType();

		// Write filesize in the database.
		$db->query('', '
			UPDATE {db_prefix}attachments
			SET 
				size = {int:filesize}, width = {int:width}, height = {int:height}, 
				mime_type = {string:mime_type}
			WHERE id_attach = {int:current_attachment}',
			[
				'filesize' => $thumb_image->getFilesize(),
				'width' => (int) $width,
				'height' => (int) $height,
				'current_attachment' => $attachID,
				'mime_type' => $mime_type,
			]
		);

		// Retain this globally in case the script wants it.
		$modSettings['new_avatar_data'] = [
			'id' => $attachID,
			'filename' => $destName,
			'type' => 1,
		];

		return true;
	}

	// Having a problem with image manipulation, rotation, resize, etc.
	$db->query('', '
		DELETE FROM {db_prefix}attachments
		WHERE id_attach = {int:current_attachment}',
		[
			'current_attachment' => $attachID,
		]
	);

	return false;
}

/**
 * Get the size of a specified image with better error handling.
 *
 * What it does:
 *
 * - Uses getimagesizefromstring() to determine the dimensions of an image file.
 * - Attempts to connect to the server first, so it won't time out.
 * - Attempts to read a short byte range of the file, just enough to validate
 * the mime type.
 *
 * @param string $url
 * @return array the image size as array(width, height), or -1,-1,-1 on failure
 */
function url_image_size($url)
{
	// Server Side Request Forgery (SSRF) check
	if (!UrlValidator::isValid($url))
	{
		return [-1, -1, -1];
	}

	// Can we pull this from the cache... please, please?
	$temp = [];
	if (Cache::instance()->getVar($temp, 'url_image_size-' . md5($url), 3600))
	{
		return $temp;
	}

	$url_path = parse_url($url, PHP_URL_PATH);
	$extension = pathinfo((string) $url_path, PATHINFO_EXTENSION);

	// Set a RANGE to read
	$range = match ($extension)
	{
		'jpg', 'jpeg' => 32768,
		'png', 'gif', 'bmp' => 1024,
		default => 0,
	};

	$image = new FsockFetchWebdata(['max_length' => $range]);
	$image->get_url_data($url);

	// The server may not understand Range: so let's try to fetch the entire thing
	// assuming we were not simply turned away, did not already try, and had no transport error
	if ($range !== 0 && $image->result('code') !== 200 && $image->result('code') !== 403 && empty($image->result('error')))
	{
		$image = new FsockFetchWebdata(['max_length' => 1048576]);
		$image->get_url_data($url);
	}

	// Here is the data, getimagesizefromstring does not care if it's a complete image, it only
	// searches for size headers in a given data set.
	$data = $image->result('body');
	unset($image);
	$size = !empty($data) ? @getimagesizefromstring($data) : false;

	// Well, ok, umm, fail!
	if ($size === false || empty($data))
	{
		$size = [-1, -1, -1];
	}

	// Save this for 1-hour, it's not like the image size is going to change, and if we
	// failed, no sense trying again and again!
	Cache::instance()->put('url_image_size-' . md5($url), $size, 3600);

	return $size;
}

/**
 * Function to retrieve server-stored avatar files
 *
 * @param string $directory
 * @return array
 */
function getServerStoredAvatars($directory)
{
	global $context, $txt, $modSettings;

	$result = [];
	$file_functions = FileFunctions::instance();

	// You can always have no avatar
	$result[] = [
		'filename' => 'blank.png',
		'checked' => in_array($context['member']['avatar']['server_pic'], ['', 'blank.png']),
		'name' => $txt['no_pic'],
		'is_dir' => false
	];

	// Not valid is easy
	$avatarDir = $modSettings['avatar_directory'] . (!empty($directory) ? '/' : '') . $directory;
	if (!$file_functions->isDir($avatarDir))
	{
		return $result;
	}

	// Find all avatars under, and in, the avatar directory
	$serverAvatars = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator(
			$avatarDir,
			FilesystemIterator::SKIP_DOTS
		),
		\RecursiveIteratorIterator::SELF_FIRST,
		\RecursiveIteratorIterator::CATCH_GET_CHILD
	);
	$serverAvatars = iterator_to_array($serverAvatars, false);
	usort(
		$serverAvatars,
		static fn ($left, $right) => strnatcasecmp($left->getFilename(), $right->getFilename())
	);
	$key = 0;
	foreach ($serverAvatars as $entry)
	{
		if ($entry->isDir())
		{
			// Add a new directory
			$result[] = [
				'filename' => htmlspecialchars(basename($entry), ENT_COMPAT, 'UTF-8'),
				'checked' => str_contains($context['member']['avatar']['server_pic'], basename($entry) . '/'),
				'name' => '[' . htmlspecialchars(str_replace('_', ' ', basename($entry)), ENT_COMPAT, 'UTF-8') . ']',
				'is_dir' => true,
				'files' => []
			];
			$key++;

			continue;
		}

		// Add the files under the current directory we are iterating on
		if (!in_array($entry->getFilename(), ['blank.png', 'index.php', '.htaccess']))
		{
			$extension = $entry->getExtension();
			$filename = $entry->getBasename('.' . $extension);

			// Make sure it is an image.
			if (empty(getValidMimeImageType($extension)))
			{
				continue;
			}

			$result[$key]['files'][] = [
				'filename' => htmlspecialchars($entry->getFilename(), ENT_COMPAT, 'UTF-8'),
				'checked' => $entry->getFilename() === $context['member']['avatar']['server_pic'],
				'name' => htmlspecialchars(str_replace('_', ' ', $filename), ENT_COMPAT, 'UTF-8'),
				'is_dir' => false
			];
			usort(
				$result[$key]['files'],
				static fn ($left, $right) => strnatcasecmp($left['name'], $right['name'])
			);

			if (dirname($entry->getPath()) === $modSettings['avatar_directory'])
			{
				$context['avatar_list'][] = str_replace($modSettings['avatar_directory'] . '/', '', $entry->getPathname());
			}
		}
	}

	if (count($result) > 1)
	{
		$directories = array_slice($result, 1);
		usort(
			$directories,
			static fn ($left, $right) => strnatcasecmp(trim($left['name'], '[]'), trim($right['name'], '[]'))
		);
		$result = array_merge([$result[0]], $directories);
	}

	return $result;
}

/**
 * Update an attachment's thumbnail
 *
 * @param string $filename the actual name of the file
 * @param int $id_attach the numeric attach_id
 * @param int $id_msg the numeric message the attachment is associated with
 * @param int $old_id_thumb = 0 id of thumbnail to remove, such as from our post form
 * @param string $real_filename the fully qualified hash name of where the file is
 * @return array The updated information
 */
function updateAttachmentThumbnail($filename, $id_attach, $id_msg, $old_id_thumb = 0, $real_filename = '')
{
	global $modSettings;

	$attachment = ['id_attach' => $id_attach];

	// Load our image functions, it will determine which graphics library to use
	$image = new Image($filename);

	// Image is not autorotated because it was at the time of upload (hopefully)
	$thumb_filename = (!empty($real_filename) ? $real_filename : $filename) . '_thumb';
	$thumb_image = $image->createThumbnail($modSettings['attachmentThumbWidth'], $modSettings['attachmentThumbHeight']);

	if ($thumb_image instanceof Image)
	{
		// So what folder are we putting this image in?
		$attachmentsDir = new AttachmentsDirectory($modSettings, database());
		$id_folder_thumb = $attachmentsDir->currentDirectoryId();

		// Calculate the size of the created thumbnail.
		$size = $thumb_image->getImageDimensions();
		list ($attachment['thumb_width'], $attachment['thumb_height']) = $size;
		$thumb_size = $thumb_image->getFilesize();

		// Figure out the mime type and other details
		$thumb_mime = getValidMimeImageType($size[2]);
		$thumb_ext = substr($thumb_mime, strpos($thumb_mime, '/') + 1);
		$thumb_hash = getAttachmentFilename($thumb_filename, 0, null, true);

		// Add this beauty to the database.
		$db = database();
		$db->insert('',
			'{db_prefix}attachments',
			['id_folder' => 'int', 'id_msg' => 'int', 'attachment_type' => 'int', 'filename' => 'string-255', 'file_hash' => 'string-40', 'size' => 'int', 'width' => 'int', 'height' => 'int', 'fileext' => 'string-8', 'mime_type' => 'string-255'],
			[$id_folder_thumb, $id_msg, 3, $thumb_filename, $thumb_hash, $thumb_size, (int) $attachment['thumb_width'], (int) $attachment['thumb_height'], $thumb_ext, $thumb_mime],
			['id_attach']
		);

		$attachment['id_thumb'] = $db->insert_id('{db_prefix}attachments');
		if (!empty($attachment['id_thumb']))
		{
			$db->query('', '
				UPDATE {db_prefix}attachments
				SET id_thumb = {int:id_thumb}
				WHERE id_attach = {int:id_attach}',
				[
					'id_thumb' => $attachment['id_thumb'],
					'id_attach' => $attachment['id_attach'],
				]
			);

			$thumb_realname = getAttachmentFilename($thumb_filename, $attachment['id_thumb'], $id_folder_thumb, false, $thumb_hash);
			if (file_exists($filename . '_thumb'))
			{
				rename($filename . '_thumb', $thumb_realname);
			}

			// Do we need to remove an old thumbnail?
			if (!empty($old_id_thumb))
			{
				require_once(SUBSDIR . '/ManageAttachments.subs.php');
				removeAttachments(['id_attach' => $old_id_thumb], '', false, false);
			}
		}
	}

	return $attachment;
}

/**
 * Compute and return the total size of attachments to a single message.
 *
 * @param int $id_msg
 * @param bool $include_count = true if true, it also returns the attachments count
 * @return int[]
 */
function attachmentsSizeForMessage($id_msg, $include_count = true)
{
	$db = database();

	if ($include_count)
	{
		$request = $db->fetchQuery('
			SELECT 
				COUNT(*), SUM(size)
			FROM {db_prefix}attachments
			WHERE id_msg = {int:id_msg}
				AND attachment_type = {int:attachment_type}',
			[
				'id_msg' => $id_msg,
				'attachment_type' => 0,
			]
		);
	}
	else
	{
		$request = $db->fetchQuery('
			SELECT 
				COUNT(*)
			FROM {db_prefix}attachments
			WHERE id_msg = {int:id_msg}
				AND attachment_type = {int:attachment_type}',
			[
				'id_msg' => $id_msg,
				'attachment_type' => 0,
			]
		);
	}

	$row = $request->fetch_row();

	return array_map(static function ($v) {
		return $v === null ? 0 : (int) $v;
	}, $row);
}

/**
 * Older attachments may still use this function.
 *
 * @param string $filename
 * @param int $attachment_id
 * @param string|null $dir
 * @param bool $new
 *
 * @return null|string|string[]
 */
function getLegacyAttachmentFilename($filename, $attachment_id, $dir = null, $new = false)
{
	global $modSettings;

	$clean_name = $filename;

	// Sorry, no spaces, dots, or anything else but letters allowed.
	$clean_name = preg_replace(['/\s/', '/[^\w_\.\-]/'], ['_', ''], $clean_name);

	$enc_name = $attachment_id . '_' . str_replace('.', '_', $clean_name) . md5($clean_name);
	$clean_name = preg_replace('~\.[\.]+~', '.', $clean_name);

	if (empty($attachment_id) || ($new && empty($modSettings['attachmentEncryptFilenames'])))
	{
		return $clean_name;
	}

	if ($new)
	{
		return $enc_name;
	}

	$attachmentsDir = new AttachmentsDirectory($modSettings, database());
	$path = $attachmentsDir->getCurrent();

	return file_exists($path . '/' . $enc_name) ? $path . '/' . $enc_name : $path . '/' . $clean_name;
}

/**
 * Binds a set of attachments to a message.
 *
 * @param int $id_msg
 * @param int[] $attachment_ids
 */
function bindMessageAttachments($id_msg, $attachment_ids)
{
	$db = database();

	$db->query('', '
		UPDATE {db_prefix}attachments
		SET id_msg = {int:id_msg}
		WHERE id_attach IN ({array_int:attachment_list})',
		[
			'attachment_list' => $attachment_ids,
			'id_msg' => $id_msg,
		]
	);
}

/**
 * Get an attachment's encrypted filename. If $new is true, won't check for file existence.
 *
 * - If new is set returns a hash for the db
 * - If no file hash is supplied, determines one and returns it
 * - Returns the path to the file
 *
 * @param string $filename The name of the file
 * @param int|null $attachment_id The ID of the attachment
 * @param string|null $dir Which directory it should be in (null to use current)
 * @param bool $new If this is a new attachment, if so, just returns a hash
 * @param string $file_hash The file hash
 *
 * @return string
 * @todo this currently returns the hash if new, and the full filename otherwise. Something messy like that.
 * @todo and of course everything relies on this behavior and work around it. :P. Converters included.
 */
function getAttachmentFilename($filename, $attachment_id, $dir = null, $new = false, $file_hash = '')
{
	global $modSettings;

	// Just make up a nice hash...
	if ($new)
	{
		return (new TokenHash())->generate_hash(32);
	}

	// In the case of files from the old system, do a legacy call.
	if (empty($file_hash))
	{
		return getLegacyAttachmentFilename($filename, $attachment_id, $dir, $new);
	}

	// If we were passed the directory id, use it without mutating the global settings
	$settings = $modSettings;
	if (!empty($dir))
	{
		$settings['currentAttachmentUploadDir'] = (int) $dir;
	}

	$attachmentsDir = new AttachmentsDirectory($settings, database());
	$path = $attachmentsDir->getCurrent();

	return $path . '/' . $attachment_id . '_' . $file_hash . '.elk';
}

/**
 * Returns the board and the topic the attachment belongs to.
 *
 * @param int $id_attach
 * @return int[]|bool on fail else an array of id_board, id_topic
 */
function getAttachmentPosition($id_attach)
{
	$db = database();

	// Make sure this attachment is on this board.
	$request = $db->fetchQuery('
		SELECT 
			m.id_board, m.id_topic
		FROM {db_prefix}attachments AS a
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg)
			LEFT JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE a.id_attach = {int:attach}
			AND {query_see_board}
		LIMIT 1',
		[
			'attach' => $id_attach,
		]
	);

	$attachmentData = $request->fetch_all();

	if (empty($attachmentData))
	{
		return false;
	}

	return $attachmentData[0];
}

/**
 * Simple wrapper for getimagesize
 *
 * @param string $file
 * @param string|bool $error return array or false on error
 *
 * @return array|false
 */
function elk_getimagesize($file, $error = 'array')
{
	$sizes = @getimagesize($file);

	// Can't get it, what shall we return
	if (empty($sizes))
	{
		$sizes = $error === 'array' ? [-1, -1, -1] : false;
	}

	return $sizes;
}

/**
 * Returns the path or URL of the MIME type thumbnail image based on the file extension.
 *
 * @param string $file_ext The file extension used to determine the MIME type thumbnail.
 * @param bool $url Optional. If true, returns the URL to the thumbnail; otherwise, returns the filesystem path.
 * @return string The path or URL of the corresponding MIME type thumbnail image.
 */
function returnMimeThumb($file_ext, $url = false)
{
	global $settings;

	$file_ext = strtolower((string) $file_ext);

	// These are not meant to be exhaustive, just some of the most common attached on a forum
	$generics = [
		'arc' => ['tgz', 'zip', 'rar', '7z', 'gz'],
		'doc' => ['doc', 'docx', 'wpd', 'odt'],
		'sound' => ['wav', 'mp3', 'pcm', 'aiff', 'wma', 'm4a', 'flac'],
		'video' => ['mp4', 'mgp', 'mpeg', 'mp4', 'wmv', 'mkv', 'flv', 'aiv', 'mov', 'swf'],
		'txt' => ['rtf', 'txt', 'log'],
		'presentation' => ['ppt', 'pps', 'odp'],
		'spreadsheet' => ['xls', 'xlr', 'ods'],
		'web' => ['html', 'htm']
	];
	foreach ($generics as $generic_extension => $generic_types)
	{
		if (in_array($file_ext, $generic_types))
		{
			$file_ext = $generic_extension;
			break;
		}
	}

	static $distinct = ['arc', 'doc', 'sound', 'video', 'txt', 'presentation', 'spreadsheet', 'web',
							 'c', 'cpp', 'css', 'csv', 'java', 'js', 'pdf', 'php', 'sql', 'xml'];

	if (empty($settings) || (empty($settings['theme_dir']) && empty($settings['default_theme_dir'])))
	{
		ThemeLoader::loadEssentialThemeData();
	}

	if (!in_array($file_ext, $distinct, true))
	{
		$file_ext = 'default';
	}

	// Look in the current theme first, then fall back to the default theme
	$themes = [];
	if (!empty($settings['theme_dir']))
	{
		$themes[] = [$settings['theme_dir'], $settings['theme_url'] ?? ''];
	}

	if (!empty($settings['default_theme_dir']))
	{
		$themes[] = [$settings['default_theme_dir'], $settings['default_theme_url'] ?? ''];
	}

	foreach ([$file_ext, 'default'] as $name)
	{
		foreach ($themes as [$dir, $themeUrl])
		{
			if (file_exists($dir . '/images/mime_images/' . $name . '.png'))
			{
				return ($url ? $themeUrl : $dir) . '/images/mime_images/' . $name . '.png';
			}
		}
	}

	$fallback = $themes[0] ?? ['', ''];

	return ($url ? $fallback[1] : $fallback[0]) . '/images/mime_images/default.png';
}

/**
 * Returns the valid mime type for an image based on the given mime or extension.
 *
 * @param string|int $mime The mime type or extension to check.
 * @return string The valid mime type for the image, or an empty string if not valid.
 */
function getValidMimeImageType($mime)
{
	// These are the only valid image types.
	$validImageTypes = [
		-1 => 'jpg',
		// Starting from here are the IMAGETYPE_* constants
		IMAGETYPE_GIF => 'gif',
		IMAGETYPE_JPEG => 'jpeg',
		IMAGETYPE_PNG => 'png',
		IMAGETYPE_PSD => 'psd',
		IMAGETYPE_BMP => 'bmp',
		IMAGETYPE_TIFF_II => 'tiff',
		IMAGETYPE_TIFF_MM => 'tiff',
		IMAGETYPE_JPC => 'jpeg',
		IMAGETYPE_IFF => 'iff',
		IMAGETYPE_WBMP => 'bmp',
		IMAGETYPE_WEBP => 'webp',
		IMAGETYPE_AVIF => 'avif'
	];

	$ext = (int) $mime > 0 && isset($validImageTypes[(int) $mime]) ? $validImageTypes[(int) $mime] : '';
	if (empty($ext) && is_string($mime))
	{
		$pos = strpos($mime, '/');
		$ext = strtolower(trim($pos !== false ? substr($mime, $pos + 1) : $mime, '/'));
	}

	return in_array($ext, $validImageTypes, true) ? 'image/' . $ext : '';
}

/**
 * This function returns the mimeType of a file using the best means available
 *
 * @param string $filename
 * @return string
 */
function getMimeType($filename)
{
	$mimeType = '';

	// Check only existing readable files
	if (!file_exists($filename) || !is_readable($filename))
	{
		return '';
	}

	// Try finfo, this is the preferred way
	if (function_exists('finfo_open'))
	{
		$finfo = finfo_open(FILEINFO_MIME);
		$mimeType = finfo_file($finfo, $filename);
		finfo_close($finfo);
	}
	// No finfo? What? let's try the old mime_content_type
	elseif (function_exists('mime_content_type'))
	{
		$mimeType = mime_content_type($filename);
	}
	// Try using an exec call
	elseif (function_exists('exec'))
	{
		$mineFilename = escapeshellarg($filename);
		$mimeType = @exec("/usr/bin/file -i -b $mineFilename");
	}

	// Still nothing? We should at least be able to get images correct
	if (empty($mimeType))
	{
		$imageData = elk_getimagesize($filename, 'none');
		if (!empty($imageData['mime']))
		{
			$mimeType = $imageData['mime'];
		}
	}

	// Account for long responses like text/plain; charset=us-ascii
	if (!empty($mimeType) && strpos($mimeType, ';'))
	{
		list($mimeType,) = explode(';', $mimeType);
	}

	return $mimeType;
}
