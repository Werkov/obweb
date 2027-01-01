<?php

namespace OOB;

use Nette\Caching\Cache;
use Nette\Caching\IStorage;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Nette\Utils\Html;

/**
 * Proof-of-work anti-spam control using the ALTCHA widget (https://altcha.org).
 *
 * Stateless: the challenge is signed with HMAC and embedded into the page, so no
 * session is needed. Uses the ALTCHA v1 challenge format (supported by widget v3):
 *   challenge = sha256(salt . number), signature = hmac_sha256(challenge, key)
 *
 * The widget script must be loaded on the page (see app/templates/@altcha.latte).
 */
class AltchaControl extends BaseControl {

    const ALGORITHM = 'SHA-256';

    /** @var int upper bound of the secret number (difficulty) */
    public static $maxNumber = 100000;

    /** @var int challenge validity in seconds */
    public static $expire = 7200;

    /** @var string|NULL */
    private static $hmacKey;

    /** @var IStorage|NULL used to reject already used solutions */
    private static $storage;

    /** @var bool|NULL cached result of verification */
    private $verified;

    /**
     * Registers addAltcha() method to Nette\Forms\Container.
     * @param string $hmacKey secret key for signing challenges
     * @param IStorage|NULL $storage cache storage for replay protection
     */
    public static function register($hmacKey, ?IStorage $storage = NULL) {
        if (!is_string($hmacKey) || strlen($hmacKey) < 16) {
            throw new \Nette\InvalidArgumentException('ALTCHA HMAC key must be a string of at least 16 characters.');
        }
        self::$hmacKey = $hmacKey;
        self::$storage = $storage;
        Container::extensionMethod('addAltcha', array(__CLASS__, 'addAltcha'));
    }

    /**
     * Returns HMAC key stored in the file, generates it when the file does not exist.
     * @param string $file
     * @return string
     */
    public static function loadKeyFile($file) {
        $key = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if (strlen($key) < 16) {
            $key = bin2hex(random_bytes(32));
            $tmp = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $key) === FALSE || !@rename($tmp, $file)) {
                @unlink($tmp);
                throw new \Nette\IOException("Unable to write ALTCHA key file '$file'.");
            }
            @chmod($file, 0600);
        }
        return $key;
    }

    /**
     * Form container extension method. Do not call directly.
     * @return AltchaControl
     */
    public static function addAltcha(Container $container, $name, $label = NULL) {
        $control = new static($label);
        $control->addRule(Form::FILLED, 'Potvrďte prosím, že nejste robot.')
                ->addRule(array(__CLASS__, 'validateAltcha'), 'Ověření, že nejste robot, selhalo. Zkuste to prosím znovu.');
        return $container[$name] = $control;
    }

    /**
     * @return array challenge in ALTCHA v1 format
     */
    public static function createChallenge() {
        $salt = bin2hex(random_bytes(12)) . '?expires=' . (time() + self::$expire);
        $challenge = hash('sha256', $salt . random_int(0, self::$maxNumber));
        return array(
            'algorithm' => self::ALGORITHM,
            'challenge' => $challenge,
            'maxnumber' => self::$maxNumber,
            'salt' => $salt,
            'signature' => hash_hmac('sha256', $challenge, self::getKey()),
        );
    }

    /**
     * Verifies base64 encoded payload submitted by the widget.
     * @param string|NULL $payload
     * @param bool $markUsed remember the solution so it cannot be submitted again
     * @return bool
     */
    public static function verifyPayload($payload, $markUsed = TRUE) {
        if (!is_string($payload) || $payload === '' || strlen($payload) > 2048) {
            return FALSE;
        }
        $data = json_decode((string) base64_decode($payload, TRUE), TRUE);
        if (!is_array($data)) {
            return FALSE;
        }
        foreach (array('algorithm', 'challenge', 'salt', 'signature') as $key) {
            if (!isset($data[$key]) || !is_string($data[$key])) {
                return FALSE;
            }
        }
        $number = isset($data['number']) ? $data['number'] : NULL;
        if (!is_int($number) || $number < 0 || $number > self::$maxNumber || $data['algorithm'] !== self::ALGORITHM) {
            return FALSE;
        }

        $params = array();
        $pos = strpos($data['salt'], '?');
        parse_str($pos === FALSE ? '' : substr($data['salt'], $pos + 1), $params);
        $expires = isset($params['expires']) && is_string($params['expires']) && ctype_digit($params['expires']) ? (int) $params['expires'] : 0;
        if ($expires < time() || $expires > time() + self::$expire) {
            return FALSE;
        }

        if (!hash_equals(hash_hmac('sha256', $data['challenge'], self::getKey()), $data['signature'])
                || !hash_equals(hash('sha256', $data['salt'] . $number), $data['challenge'])) {
            return FALSE;
        }

        if (self::$storage !== NULL) {
            $cache = new Cache(self::$storage, 'OOB.Altcha');
            if ($cache->load($data['signature']) !== NULL) {
                return FALSE;
            }
            if ($markUsed) {
                $cache->save($data['signature'], TRUE, array(Cache::EXPIRE => $expires));
            }
        }
        return TRUE;
    }

    /**
     * Validator for addRule(). Do not call directly.
     * @return bool
     */
    public static function validateAltcha(AltchaControl $control) {
        if ($control->verified === NULL) {
            $control->verified = self::verifyPayload($control->getValue());
        }
        return $control->verified;
    }

    public function setValue($value) {
        $this->value = is_string($value) ? $value : NULL;
        $this->verified = NULL;
        return $this;
    }

    public function getControl() {
        $this->setOption('rendered', TRUE);
        return Html::el('altcha-widget')->addAttributes(array(
                    'id' => $this->getHtmlId(),
                    'name' => $this->getHtmlName(),
                    'challenge' => json_encode(self::createChallenge()),
                    'auto' => 'onfocus',
                    'language' => 'cs',
                ));
    }

    public function getLabel($caption = NULL) {
        $label = parent::getLabel($caption);
        $label->for = NULL;
        return $label;
    }

    private static function getKey() {
        if (self::$hmacKey === NULL) {
            throw new \Nette\InvalidStateException(__CLASS__ . ' is not registered.');
        }
        return self::$hmacKey;
    }

}
