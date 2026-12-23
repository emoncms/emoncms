<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Lib/enum.php';
require_once __DIR__ . '/../../Modules/input/input_model.php';
require_once __DIR__ . '/../../Modules/feed/feed_model.php';

/**
 * Statement stub: answers the ownership lookup, records updates.
 */
class ProcesslistFakeStatement
{
    private $db;
    private $sql;
    private $params = array();
    private $out;

    public function __construct($db, $sql)
    {
        $this->db = $db;
        $this->sql = $sql;
    }

    public function bind_param($types, &...$params)
    {
        $this->params = $params;
        return true;
    }

    public function execute()
    {
        if (strpos($this->sql, 'UPDATE') === 0) {
            $this->db->updates[] = $this->params;
            $this->db->affected_rows = 1;
        }
        return true;
    }

    public function bind_result(&$out)
    {
        $this->out = &$out;
        return true;
    }

    public function fetch()
    {
        list($userid, $id) = $this->params;
        if (!isset($this->db->owners[$id]) || $this->db->owners[$id] !== $userid) return null;
        $this->out = $id;
        return true;
    }

    public function close()
    {
        return true;
    }
}

class ProcesslistFakeDb
{
    public $owners = array(1 => 10, 2 => 20); // id => userid
    public $updates = array();
    public $affected_rows = 0;

    public function prepare($sql)
    {
        return new ProcesslistFakeStatement($this, $sql);
    }
}

class ProcesslistFakeProcess
{
    public function validate_processlist($userid, $id, $processlist, $context)
    {
        return array('success' => true, 'processlist' => 'process__log_to_feed:5');
    }
}

/**
 * set_processlist() only updates inputs and feeds that belong to the user.
 */
class ProcesslistOwnershipTest extends TestCase
{
    private function model($class, $db)
    {
        $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach (array('mysqli' => $db, 'redis' => false) as $name => $value) {
            $property = new ReflectionProperty($class, $name);
            $property->setValue($model, $value);
        }
        return $model;
    }

    public static function models(): array
    {
        return array('input' => array('Input'), 'feed' => array('Feed'));
    }

    /**
     * @dataProvider models
     */
    public function testOwnerCanSetProcesslist($class): void
    {
        $db = new ProcesslistFakeDb();
        $result = $this->model($class, $db)->set_processlist(20, 2, '[]', new ProcesslistFakeProcess());
        $this->assertTrue($result['success']);
        $this->assertSame(array(array('process__log_to_feed:5', 2)), $db->updates);
    }

    /**
     * @dataProvider models
     */
    public function testOtherUserIsRefused($class): void
    {
        $db = new ProcesslistFakeDb();
        $result = $this->model($class, $db)->set_processlist(20, 1, '[]', new ProcesslistFakeProcess());
        $this->assertFalse($result['success']);
        $this->assertSame(array(), $db->updates);
    }

    /**
     * @dataProvider models
     */
    public function testMissingIdIsRefused($class): void
    {
        $db = new ProcesslistFakeDb();
        $result = $this->model($class, $db)->set_processlist(20, 99, '[]', new ProcesslistFakeProcess());
        $this->assertFalse($result['success']);
        $this->assertSame(array(), $db->updates);
    }
}
