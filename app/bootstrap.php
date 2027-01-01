<?php

/**
 * OOB bootstrap file.
 *
 * @author  michal
 */
use Nette\Diagnostics\Debugger;
use Nette\Application\Routers\Route;
use Nette\Environment;

// Step 1: Load Nette Framework
// this allows load Nette Framework classes automatically so that
// you don't have to litter your code with 'require' statements
require LIBS_DIR . '/nette.min.php';

// Enable Nette Debugger for error visualisation & logging
Debugger::$logDirectory = __DIR__ . '/../log';
Debugger::$strictMode = TRUE;
Debugger::enable();


// Configure application
$configurator = new Nette\Config\Configurator;
$configurator->setTempDirectory(__DIR__ . '/../temp');

// Enable RobotLoader - this will load all classes automatically
$configurator->createRobotLoader()
        ->addDirectory(APP_DIR)
        ->addDirectory(LIBS_DIR)
        ->register();

// Create Dependency Injection container from config.neon file
$configurator->addConfig(__DIR__ . '/config/config.neon');
$container = $configurator->createContainer();

// Open an existing session before rendering sends HTTP headers.
if ($container->session->exists()) {
    $container->session->start();
}


dibi::connect($container->parameters['database']);

$container->parameters['baseUrl'] = rtrim($container->httpRequest->getUrl()->getBaseUrl(), '/');

// Step 4: Setup application router
$domain = $container->parameters['domain'];
// non-standard port (e.g. local php -S) must be part of the host mask
$port = $container->httpRequest->getUrl()->getPort();
if ($port && $port != 80 && $port != 443) {
    $domain .= "[!:$port]";
}
$router = $container->router;

Route::$defaultFlags = Route::SECURED;

// organized races at subdomains
$router[] = new Route("//<subdomain (?!www)[^/]+>.$domain/index.php", 'Organization:Homepage:default', Route::ONE_WAY);
$router[] = new Route("//<subdomain (?!www)[^/]+>.$domain/[<race>-]<presenter>[/<action>[/<id>]]", array(
            'presenter' => array(
                Route::VALUE => 'Organization:Homepage',
                Route::FILTER_TABLE => array(
                    'home' => 'Organization:Homepage',
                    'informace' => 'Organization:Info',
                    'vysledky' => 'Organization:Results',
                    'startovky' => 'Organization:Start',
                    'ostatni' => 'Organization:Other',
                ),
            ),
            'action' => array(
                Route::VALUE => 'default',
                Route::FILTER_TABLE => array(
                    'rozpis' => 'details',
                    'pokyny' => 'instructions',
                    'trate' => 'tracks',
                    'mezicasy' => 'splits',
                    'kategorie' => 'category',
                    'oddil' => 'club',
                ),
            ),
            'id' => null,
        ));
$router[] = new Route('index.php', 'Public:Homepage:default', Route::ONE_WAY);
$router[] = new Route("//[!www.]$domain/mcr11[/.*]", array(
            'presenter' => 'Public:Homepage',
            'action' => 'default',
            'q' => 'mcr11',
                ), Route::ONE_WAY);
// Redirect Authentiaction presenter and everything out of public module to HTTPS
$router[] = new Route("//[!www.]$domain/auth[/<action>[/<id>]]", 'Public:Authentication:default', Route::SECURED);
$router[] = new Route("//[!www.]$domain/<presenter ((?!public).)*\\..+>[/<action>[/<id>]]", array(), Route::SECURED);

$router[] = new Route("//[!www.]$domain/<presenter>[/<action>[/<id>]]", array(
            'presenter' => array(
                Route::VALUE => 'Public:Homepage',
                Route::FILTER_TABLE => array(
                    'poradame' => 'Public:Organization',
                    'prihlasky' => 'Application:Race',
                    'clenove' => 'Public:Member',
                    'fotografie' => 'Public:Gallery',
                    'dokumenty' => 'Public:Document',
                    'odkazy' => 'Public:Links',
                    'forum' => 'Public:Forum',
                    'ostatni' => 'Public:StaticPage',
                    'pub' => 'Public:Publication',
                    'auth' => 'Public:Authentication',
                ),
            ),
            'action' => array(
                Route::VALUE => 'default',
                Route::FILTER_TABLE => array(
                    'slozka' => 'directory',
                    'galerie' => 'gallery',
                    'clanek' => 'articleDetail',
                    'tema' => 'topic',
                    'vlakno' => 'thread',
                    'nove-vlakno' => 'newThread',
                    'profil' => 'profile',
                ),
            ),
            'id' => null,
        ));

// 4b) Register extra form controls
use Nette\Forms\Container;

Container::extensionMethod('\\Nette\\Forms\\Container::addWysiwyg', array('\\OOB\\WysiwygHelper', 'addWysiwyg'));
Container::extensionMethod('\\Nette\\Forms\\Container::addColorPicker', array('\\OOB\\ColorPickerHelper', 'addColorPicker'));

Container::extensionMethod('addDatePicker', function (Container $container, $name, $label = NULL) {
            return $container[$name] = new OOB\DatePicker($label);
        });
Container::extensionMethod('addMultipleTextSelect', function (Container $container, $name, OOB\Forms\IItemsModel $model, $label = NULL) {
            return $container[$name] = new OOB\MultipleTextSelect($model, $label);
        });
require_once LIBS_DIR . '/Forms/Altcha/AltchaControl.php';
$altchaKey = isset($container->parameters['altcha']['hmacKey'])
        ? $container->parameters['altcha']['hmacKey']
        : OOB\AltchaControl::loadKeyFile($container->parameters['tempDir'] . '/altcha.key');
OOB\AltchaControl::register($altchaKey, $container->cacheStorage);
Nette\Forms\Controls\CheckboxList::register();
\OOB\TextUrl::register();


$conf = $container->parameters['gallery'];
LayoutHelpers::$thumbDirUri = $conf['thumbPath'];

//require_once APP_DIR . '/../migration.php';
// Configure and run application
$application = $container->application;
//$application->catchExceptions = TRUE;
$application->errorPresenter = 'Error';
$application->run();


