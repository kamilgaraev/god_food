<?php

declare(strict_types=1);
namespace Theobroma\Mcp;

/** In-memory WC session. Durable cart/quote storage belongs exclusively to Shop. */
final class GuestSession extends \WC_Session
{
    public function __construct(string $owner) { $this->_customer_id = 'mcp_' . substr($owner, 0, 40); }
    public function get_session_data() { return $this->_data; }
    public function has_session() { return true; }
    public function set_customer_session_cookie($set) {}
    public function save_data($old_session_key = 0) {}
    public function get_session_cookie() { return false; }
    public function destroy_session() { $this->_data = []; }
    public function forget_session() { $this->_data = []; }
}
