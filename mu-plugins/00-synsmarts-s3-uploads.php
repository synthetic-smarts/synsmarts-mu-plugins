<?php
/**
 * Plugin Name: synsmarts S3-Uploads loader (platform)
 * License: GPL-2.0-or-later
 * Description: Platform-forced S3-Uploads (ADR-0012). Offloads wp-content/uploads
 *   to this site's private media bucket using the pod's own IAM identity,
 *   with no activation step and regardless of what wp-content contains.
 *   Loaded as a must-use plugin: the platform base image installs S3-Uploads
 *   at the path below, and the platform build places this file in the built
 *   site image's wp-content/mu-plugins/. The bucket, region, and public URL
 *   come from environment variables the platform sets on the site's pods;
 *   the credential and ACL constants are fixed by this loader.
 *
 * Source-verified (github.com/humanmade/S3-Uploads s3-uploads.php +
 * inc/namespace.php, 2026-06-30): the plugin entry hooks S3_Uploads\init on
 * plugins_loaded; init() calls enabled() then Plugin::setup() (which registers
 * the S3 stream wrapper + upload rewriting). enabled() returns true by default
 * unless S3_UPLOADS_AUTOENABLE === false, so requiring the entry file from this
 * mu-plugin — with the constants defined first and AUTOENABLE left UNSET —
 * activates rewriting without the activation hook a regular plugin needs.
 * Do NOT define S3_UPLOADS_AUTOENABLE here.
 */

// Engage only when the platform has provisioned this site's media bucket
// (S3_UPLOADS_BUCKET stays empty until it has).
$synsmarts_s3_bucket = getenv( 'S3_UPLOADS_BUCKET' );
if ( is_string( $synsmarts_s3_bucket ) && '' !== $synsmarts_s3_bucket ) {

	if ( ! defined( 'S3_UPLOADS_BUCKET' ) ) {
		define( 'S3_UPLOADS_BUCKET', $synsmarts_s3_bucket );
	}

	if ( ! defined( 'S3_UPLOADS_REGION' ) ) {
		$synsmarts_s3_region = getenv( 'S3_UPLOADS_REGION' );
		define(
			'S3_UPLOADS_REGION',
			( is_string( $synsmarts_s3_region ) && '' !== $synsmarts_s3_region )
				? $synsmarts_s3_region
				: 'us-east-1'
		);
	}

	// Credentials come from the AWS SDK default chain — the pod's own IAM role
	// via a web-identity token — never static access keys (ADR-0093).
	if ( ! defined( 'S3_UPLOADS_USE_INSTANCE_PROFILE' ) ) {
		define( 'S3_UPLOADS_USE_INSTANCE_PROFILE', true );
	}

	// Media buckets are BucketOwnerEnforced (ADR-0012): per-object ACLs like
	// public-read are rejected; public serving is controlled by bucket policy
	// and the CDN instead.
	if ( ! defined( 'S3_UPLOADS_OBJECT_ACL' ) ) {
		define( 'S3_UPLOADS_OBJECT_ACL', 'bucket-owner-full-control' );
	} elseif ( 'bucket-owner-full-control' !== S3_UPLOADS_OBJECT_ACL ) {
		error_log(
			sprintf(
				'S3_UPLOADS_OBJECT_ACL=%s will fail on BucketOwnerEnforced buckets; expect AccessControlListNotSupported on upload',
				(string) S3_UPLOADS_OBJECT_ACL
			)
		);
	}

	// Private attachments are not a platform feature. BucketOwnerEnforced rejects
	// every PutObjectAcl mutation, so attachment access stays bucket-policy scoped.
	add_filter( 's3_uploads_is_attachment_private', '__return_false', PHP_INT_MAX );

	$synsmarts_s3_bucket_url = getenv( 'S3_UPLOADS_BUCKET_URL' );
	if ( is_string( $synsmarts_s3_bucket_url ) && '' !== $synsmarts_s3_bucket_url
		&& ! defined( 'S3_UPLOADS_BUCKET_URL' ) ) {
		define( 'S3_UPLOADS_BUCKET_URL', $synsmarts_s3_bucket_url );
	}

	// S3-Uploads is installed at this platform path by the base image. Requiring
	// the composer autoloader (AWS SDK + plugin classes) then the plugin entry
	// registers S3_Uploads\init on plugins_loaded; with AUTOENABLE unset, init()
	// runs setup() and rewriting becomes active.
	$synsmarts_s3_uploads_base = '/usr/local/share/synsmarts/s3-uploads';
	if ( is_readable( $synsmarts_s3_uploads_base . '/vendor/autoload.php' ) ) {
		require_once $synsmarts_s3_uploads_base . '/vendor/autoload.php';
		if ( is_readable( $synsmarts_s3_uploads_base . '/s3-uploads.php' ) ) {
			require_once $synsmarts_s3_uploads_base . '/s3-uploads.php';
		} else {
			error_log( 'synsmarts S3-Uploads: ' . $synsmarts_s3_uploads_base . '/s3-uploads.php is not readable; media offload inactive for this tenant' );
		}
	} else {
		error_log( 'synsmarts S3-Uploads: ' . $synsmarts_s3_uploads_base . '/vendor/autoload.php is not readable; media offload inactive for this tenant' );
	}
}

// Immutable-image hardening (ADR-0005): image-served php-fpm pods run an
// immutable image, so dashboard plugin/theme installs, updates, and the
// file editor are disabled there — anything installed that way would vanish
// on the next deploy; code changes go through the workspace and a deploy.
// The platform sets SYNSMARTS_DISALLOW_FILE_MODS=true on exactly those
// image-served containers; workspace-mounted workloads (cron, shell,
// legacy workspace-served sites) leave it unset so installs there keep
// working. define-if-not-defined on purpose: a site's own wp-config.php
// definition wins over this default.
if ( filter_var( getenv( 'SYNSMARTS_DISALLOW_FILE_MODS' ), FILTER_VALIDATE_BOOLEAN ) ) {
	if ( ! defined( 'DISALLOW_FILE_MODS' ) ) {
		define( 'DISALLOW_FILE_MODS', true );
	}
	if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
		define( 'DISALLOW_FILE_EDIT', true );
	}
}
