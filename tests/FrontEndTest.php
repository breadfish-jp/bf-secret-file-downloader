<?php

namespace Breadfish\SecretFileDownloader\Tests;

use Breadfish\SecretFileDownloader\FrontEnd;
use WP_Mock\Tools\TestCase;
use WP_Mock;

/**
 * Test cases for FrontEnd class
 */
class FrontEndTest extends TestCase {

    private $frontend;

    public function setUp(): void {
        parent::setUp();
        WP_Mock::setUp();
        $this->frontend = new FrontEnd();
    }

    public function tearDown(): void {
        WP_Mock::tearDown();
        parent::tearDown();
    }

    /**
     * Test that FrontEnd class can be instantiated
     */
    public function test_constructor() {
        $this->assertInstanceOf( FrontEnd::class, $this->frontend );
    }

    /**
     * Test that init method is callable
     */
    public function test_init_callable() {
        $this->assertTrue( is_callable( array( $this->frontend, 'init' ) ) );
    }

    /**
     * Test that handle_file_download method is callable
     */
    public function test_handle_file_download_callable() {
        $this->assertTrue( is_callable( array( $this->frontend, 'handle_file_download' ) ) );
    }

    /**
     * Test private methods exist
     */
    public function test_private_methods_exist() {
        $reflection = new \ReflectionClass( $this->frontend );

        $private_methods = [
            'log_download',
            'get_client_ip',
            'check_authentication',
            'check_user_role',
            'is_session_timeout',
            'clear_auth_sessions'
        ];

        foreach ( $private_methods as $method ) {
            $this->assertTrue(
                $reflection->hasMethod( $method ),
                "Private method {$method} should exist"
            );
        }
    }

    /**
     * Test session timeout functionality
     */
    public function test_session_timeout_functionality() {
        $reflection = new \ReflectionClass( $this->frontend );
        $is_session_timeout = $reflection->getMethod( 'is_session_timeout' );
        $is_session_timeout->setAccessible( true );

        // Mock get_option for timeout setting
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_timeout', 30 )
            ->andReturn( 30 );

        // Mock get_option for settings change timestamp
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_settings_changed', 0 )
            ->andReturn( 0 );

        // Test case 1: No timestamp set - should timeout
        $_SESSION = [];
        $result = $is_session_timeout->invoke( $this->frontend );
        $this->assertTrue( $result, 'Should timeout when no timestamp is set' );

        // Test case 2: Recent timestamp - should not timeout  
        $_SESSION['bf_auth_timestamp'] = time() - 300; // 5 minutes ago
        $result = $is_session_timeout->invoke( $this->frontend );
        $this->assertFalse( $result, 'Should not timeout for recent timestamp' );

        // Test case 3: Old timestamp - should timeout
        $_SESSION['bf_auth_timestamp'] = time() - 2000; // 33+ minutes ago
        $result = $is_session_timeout->invoke( $this->frontend );
        $this->assertTrue( $result, 'Should timeout for old timestamp' );
    }

    /**
     * Test session invalidation due to settings change
     */
    public function test_session_invalidation_on_settings_change() {
        $reflection = new \ReflectionClass( $this->frontend );
        $is_session_timeout = $reflection->getMethod( 'is_session_timeout' );
        $is_session_timeout->setAccessible( true );

        // Mock get_option for timeout setting
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_timeout', 30 )
            ->andReturn( 30 );

        // Test case: Settings changed after authentication - should invalidate
        $_SESSION['bf_auth_timestamp'] = time() - 300; // 5 minutes ago
        
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_settings_changed', 0 )
            ->andReturn( time() - 60 ); // Settings changed 1 minute ago

        $result = $is_session_timeout->invoke( $this->frontend );
        $this->assertTrue( $result, 'Should timeout when settings changed after authentication' );
    }

    /**
     * Test session clearing functionality
     */
    public function test_clear_auth_sessions() {
        $reflection = new \ReflectionClass( $this->frontend );
        $clear_auth_sessions = $reflection->getMethod( 'clear_auth_sessions' );
        $clear_auth_sessions->setAccessible( true );

        // Set up session variables
        $_SESSION['bf_simple_auth_verified'] = true;
        $_SESSION['bf_directory_simple_auth_verified'] = true;
        $_SESSION['bf_auth_timestamp'] = time();

        // Call method
        $clear_auth_sessions->invoke( $this->frontend );

        // Verify all auth sessions are cleared
        $this->assertArrayNotHasKey( 'bf_simple_auth_verified', $_SESSION );
        $this->assertArrayNotHasKey( 'bf_directory_simple_auth_verified', $_SESSION );
        $this->assertArrayNotHasKey( 'bf_auth_timestamp', $_SESSION );
    }

    /**
     * private メソッドを呼び出す
     *
     * @param string $name メソッド名
     * @param array  $args 引数
     * @return mixed 戻り値
     */
    private function invoke_private( $name, array $args = array() ) {
        $method = ( new \ReflectionClass( $this->frontend ) )->getMethod( $name );
        $method->setAccessible( true );
        return $method->invokeArgs( $this->frontend, $args );
    }

    /**
     * 認証の有効期限まわりの get_option をモックする
     *
     * @param int $settings_changed 認証設定を変更した時刻
     */
    private function mock_auth_timeout_options( $settings_changed = 0 ) {
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_timeout', 30 )
            ->andReturn( 30 );
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_settings_changed', 0 )
            ->andReturn( $settings_changed );
        WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
        WP_Mock::userFunction( 'sanitize_text_field' )->andReturnArg( 0 );
    }

    /**
     * ディレクトリ A のパスワードで認証しても、パスワードの違うディレクトリ B には入れない
     */
    public function test_directory_simple_auth_is_scoped_to_directory() {
        $this->mock_auth_timeout_options();
        $_SESSION = array();

        // ディレクトリ A で正しいパスワードを送る
        $_POST = array( 'simple_auth_password' => 'password-a' );
        $this->assertTrue( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-a', 'dir-a' ) ) );

        // 次のリクエストで、パスワードを送らずにディレクトリ B を開く
        $_POST = array();
        $this->assertFalse(
            $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-b', 'dir-b' ) ),
            'ディレクトリ A の認証でディレクトリ B に入れてはいけない'
        );

        // ディレクトリ A にはパスワードを送らずに入れる
        $this->assertTrue( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-a', 'dir-a' ) ) );

        $_POST = array();
    }

    /**
     * 旧バージョンの形式（true だけの記録）のセッションでは入れない
     */
    public function test_directory_simple_auth_ignores_legacy_session_flag() {
        $this->mock_auth_timeout_options();
        $_POST = array();
        $_SESSION = array(
            'bf_directory_simple_auth_verified' => true,
            'bf_auth_timestamp'                 => time(),
        );

        $this->assertFalse( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-b', 'dir-b' ) ) );

        // 認証すると、新しい形式で記録し直される
        $_POST = array( 'simple_auth_password' => 'password-b' );
        $this->assertTrue( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-b', 'dir-b' ) ) );
        $this->assertIsArray( $_SESSION['bf_directory_simple_auth_verified'] );
        $this->assertArrayHasKey( 'dir-b', $_SESSION['bf_directory_simple_auth_verified'] );

        $_POST = array();
    }

    /**
     * ディレクトリ別の認証は、有効期限切れと設定変更で無効になる
     */
    public function test_directory_simple_auth_expires() {
        $_POST = array();

        // 有効期限（30分）切れ
        $this->mock_auth_timeout_options();
        $_SESSION = array( 'bf_directory_simple_auth_verified' => array( 'dir-a' => time() - 2000 ) );
        $this->assertFalse( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-a', 'dir-a' ) ) );
        $this->assertArrayNotHasKey( 'dir-a', $_SESSION['bf_directory_simple_auth_verified'] );
    }

    /**
     * 認証後に管理者が設定を変えたら、ディレクトリ別の認証は無効になる
     */
    public function test_directory_simple_auth_invalidated_by_settings_change() {
        $_POST = array();
        $this->mock_auth_timeout_options( time() - 60 );
        $_SESSION = array( 'bf_directory_simple_auth_verified' => array( 'dir-a' => time() - 300 ) );
        $this->assertFalse( $this->invoke_private( 'check_simple_auth_for_directory', array( 'password-a', 'dir-a' ) ) );
    }

    /**
     * check_authentication は渡されたディレクトリ名でディレクトリ認証設定を探す
     */
    public function test_check_authentication_uses_given_directory() {
        $_POST = array();
        $_SESSION = array();
        unset( $_SERVER['REQUEST_METHOD'] );

        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_directory_auths', array() )
            ->andReturn( array(
                'admin-only' => array(
                    'auth_methods'  => array( 'logged_in' ),
                    'allowed_roles' => array( 'administrator' ),
                ),
            ) );
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_auth_methods', array( 'logged_in' ) )
            ->andReturn( array( 'logged_in' ) );
        WP_Mock::userFunction( 'get_option' )
            ->with( 'bf_sfd_allowed_roles', array( 'administrator' ) )
            ->andReturn( array( 'administrator', 'subscriber' ) );
        WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
        WP_Mock::userFunction( 'wp_get_current_user' )->andReturn(
            new class() {
                public $roles = array( 'subscriber' );
                public function exists() {
                    return true;
                }
            }
        );

        // 管理者だけのディレクトリには、購読者は入れない
        $this->assertFalse( $this->invoke_private( 'check_authentication', array( 'admin-only' ) ) );
        // ディレクトリ認証設定の無いディレクトリは、共通の設定（購読者を許可）で判定する
        $this->assertTrue( $this->invoke_private( 'check_authentication', array( 'public' ) ) );
    }
}