<?php
/**
 * Plugin bootstrap.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social;

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Bluesky_Account;
use ForWP\Social\Auth\DevTo_Account;
use ForWP\Social\Auth\Giphy_Account;
use ForWP\Social\Auth\DailyDev_Account;
use ForWP\Social\Auth\Dailymotion_Account;
use ForWP\Social\Auth\GitHub_Pages_Account;
use ForWP\Social\Auth\Hashnode_Account;
use ForWP\Social\Auth\Mastodon_Account;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Auth\WorldProgramming_Account;
use ForWP\Social\Core\Module_Registry;
use ForWP\Social\Database\Schema;
use ForWP\Social\Modules\Posting\Queue;
use ForWP\Social\Modules\Toolbar\Toolbar;
use ForWP\Social\Rest\Rest_Analytics;
use ForWP\Social\Rest\Rest_Jobs;
use ForWP\Social\Rest\Rest_Link;
use ForWP\Social\Rest\Rest_Oauth;
use ForWP\Social\Rest\Rest_TikTok;
use ForWP\Social\Rest\Rest_Toolbar;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin singleton.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Boot hooks.
	 *
	 * @return void
	 */
	public function boot(): void {
		Schema::maybe_upgrade();
		Queue::register_interval();
		OAuth_Controller::instance()->boot();
		Bluesky_Account::boot();
		DevTo_Account::boot();
		Hashnode_Account::boot();
		GitHub_Pages_Account::boot();
		DailyDev_Account::boot();
		WorldProgramming_Account::boot();
		Giphy_Account::boot();
		Mastodon_Account::boot();
		Dailymotion_Account::boot();
		Admin_Menu::instance()->boot();
		Rest_Oauth::register();
		Rest_Jobs::register();
		Rest_Link::register();
		Rest_Analytics::register();
		Rest_TikTok::register();
		Rest_Toolbar::register();
		Toolbar::boot();
		\ForWP\Social\Modules\Analytics\Analytics::boot();

		// Modules register on init so third-party plugins can add theirs via forwp_social_modules.
		add_action( 'init', array( Module_Registry::class, 'boot_enabled' ), 5 );
	}
}
