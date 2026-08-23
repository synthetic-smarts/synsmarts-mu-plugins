<?php
/**
 * Plugin Name: synsmarts S3-Uploads loader (platform)
 * License: GPL-2.0-or-later
 * Description: Platform-forced S3-Uploads (ADR-0012). Offloads wp-content/uploads
 *   to the per-tenant -media bucket via IRSA, with no activation step and
 *   regardless of customer wp-content. Loaded as a must-use plugin; the base
 *   image (images/wordpress/Dockerfile) installs S3-Uploads at the platform path
 *   below, and builds/strategies/wordpress.py copies this file into the built
 *   image's wp-content/mu-plugins/. Constants come from the chart-set env
 *   (renderer/helm_values.py -> charts/wordpress rollout S3_UPLOADS_* env).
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

// Engage only when the platform has provisioned a media bucket for this tenant
// (the renderer leaves S3_UPLOADS_BUCKET empty until -media is granted).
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

	// IRSA: use the AWS SDK default credential chain (web-identity token from the
	// annotated service account, ADR-0093), never static keys.
	if ( ! defined( 'S3_UPLOADS_USE_INSTANCE_PROFILE' ) ) {
		define( 'S3_UPLOADS_USE_INSTANCE_PROFILE', true );
	}

	// Tenant buckets are BucketOwnerEnforced (ADR-0012): public-read/private
	// writes fail, while public serving is controlled by bucket policy and CDN.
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

// Immutable-image hardening (ADR-0005, wordpress-security guide §55): in the
// image-served production model, dashboard plugin/theme installs, updates, and
// the file editor are disabled — code changes go shell -> preview -> deploy.
// Gated on an env flag so the per-tenant PREVIEW environment (which serves the
// live workspace and MUST allow edits) leaves it unset. The prod Rollout sets
// SYNSMARTS_DISALLOW_FILE_MODS=true (wired in the Slice C chart rework).
if ( filter_var( getenv( 'SYNSMARTS_DISALLOW_FILE_MODS' ), FILTER_VALIDATE_BOOLEAN ) ) {
	if ( ! defined( 'DISALLOW_FILE_MODS' ) ) {
		define( 'DISALLOW_FILE_MODS', true );
	}
	if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
		define( 'DISALLOW_FILE_EDIT', true );
	}
}
