<?php
/**
 * Notification channel contract for ResidBan.
 *
 * Enables future messaging providers (Rubika, Bale, Slack, etc.) without changing
 * the dispatcher or order event pipeline.
 *
 * @package SirAmirTey\ResidBan\Channels
 */

namespace SirAmirTey\ResidBan\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Channel_Interface
 */
interface Channel_Interface {

	/**
	 * Unique channel identifier slug (e.g. 'telegram').
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable channel label.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether this channel is enabled in plugin settings.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool;

	/**
	 * Whether minimum credentials/targets are configured for this channel.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Verify credentials and server connectivity.
	 *
	 * @param array<string, mixed> $overrides Optional runtime overrides (token, proxy_url, timeout).
	 * @return array<string, mixed>
	 */
	public function test_connection( array $overrides = array() ): array;

	/**
	 * Discover available target chats/rooms/recipients if supported.
	 *
	 * @param array<string, mixed> $overrides Optional runtime overrides.
	 * @return array<string, mixed>
	 */
	public function discover_targets( array $overrides = array() ): array;

	/**
	 * Send a formatted text/HTML message to a single target.
	 *
	 * @param string               $target    Destination chat ID or channel handle.
	 * @param string               $html      Formatted message body.
	 * @param int                  $timeout   HTTP timeout in seconds.
	 * @param array<string, mixed> $overrides Optional runtime overrides.
	 * @return array<string, mixed>
	 */
	public function send_text( string $target, string $html, int $timeout = 12, array $overrides = array() ): array;

	/**
	 * Send a file attachment (image/PDF) with caption, falling back safely to text when needed.
	 *
	 * @param string               $target        Destination chat ID or channel handle.
	 * @param string               $file_path     Absolute local file path to the attachment.
	 * @param string               $mime_type     Detected MIME type.
	 * @param string               $caption_html  Short HTML caption (<= 1024 chars for Telegram).
	 * @param int                  $timeout       HTTP timeout in seconds.
	 * @param array<string, mixed> $overrides     Optional runtime overrides.
	 * @param string               $fallback_text Full text message used when media upload cannot proceed.
	 * @return array<string, mixed>
	 */
	public function send_attachment(
		string $target,
		string $file_path,
		string $mime_type,
		string $caption_html,
		int $timeout = 15,
		array $overrides = array(),
		string $fallback_text = ''
	): array;
}
