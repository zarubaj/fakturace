<?php

declare(strict_types=1);

namespace App\Presentation\Router;

use Nette\Application\Routers\RouteList;


/** České URL webu; API (/api/v1), MCP (/mcp) a OAuth endpointy mají vlastní presentery. */
final class RouterFactory
{
	public static function create(): RouteList
	{
		$router = new RouteList;

		// OAuth 2.1 a metadata pro MCP klienty (RFC 8414, RFC 9728)
		$router->addRoute('.well-known/oauth-authorization-server[/<path .*>]', 'Api:OAuth:metadata');
		$router->addRoute('.well-known/oauth-protected-resource[/<path .*>]', 'Api:OAuth:resourceMetadata');
		$router->addRoute('oauth/authorize', 'OAuth:authorize');
		$router->addRoute('oauth/token', 'Api:OAuth:token');
		$router->addRoute('oauth/revoke', 'Api:OAuth:revoke');

		// REST API a MCP server
		$router->addRoute('api/v1[/<path .+>]', 'Api:Rest:default');
		$router->addRoute('mcp', 'Mcp:Server:default');

		$router->addRoute('prihlaseni', 'Sign:in');
		$router->addRoute('prihlaseni/overeni', 'Sign:twoFactor');
		$router->addRoute('registrace[/<step \d>]', 'Sign:up');
		$router->addRoute('odhlaseni', 'Sign:out');

		// faktury a výzvy k úhradě: jeden presenter, pevný parametr kind (faktury první – odkaz bez kind je faktura)
		foreach (['faktury' => 'invoice', 'vyzvy' => 'proforma', 'opravne-doklady' => 'correction'] as $path => $kind) {
			$router->addRoute($path, ['presenter' => 'Invoice', 'action' => 'default', 'kind' => $kind]);
			$router->addRoute("$path/nova", ['presenter' => 'Invoice', 'action' => 'edit', 'kind' => $kind]);
			$router->addRoute("$path/<id \\d+>/upravit", ['presenter' => 'Invoice', 'action' => 'edit', 'kind' => $kind]);
			$router->addRoute("$path/<id \\d+>/pdf", ['presenter' => 'Invoice', 'action' => 'pdf', 'kind' => $kind]);
			$router->addRoute("$path/<id \\d+>/zdroj", ['presenter' => 'Invoice', 'action' => 'source', 'kind' => $kind]);
			$router->addRoute("$path/<id \\d+>", ['presenter' => 'Invoice', 'action' => 'detail', 'kind' => $kind]);
		}

		$router->addRoute('pravidelne', 'Recurring:default');
		$router->addRoute('pravidelne/nova', 'Recurring:edit');
		$router->addRoute('pravidelne/<id \d+>/upravit', 'Recurring:edit');
		$router->addRoute('pravidelne/<id \d+>', 'Recurring:detail');

		$router->addRoute('kontakty', 'Contact:default');
		$router->addRoute('kontakty/novy', 'Contact:edit');
		$router->addRoute('kontakty/<id \d+>', 'Contact:edit');

		$router->addRoute('dane[/<year \d{4}>]', 'Tax:default');

		$router->addRoute('prijate-doklady', 'Expense:default');
		$router->addRoute('prijate-doklady/novy', 'Expense:edit');
		$router->addRoute('prijate-doklady/<id \d+>/upravit', 'Expense:edit');
		$router->addRoute('prijate-doklady/<id \d+>/prilohy/<attachmentId \d+>', 'Expense:attachment');
		$router->addRoute('prijate-doklady/<id \d+>', 'Expense:detail');

		$router->addRoute('prijmy-a-vydaje', 'Finance:default');
		$router->addRoute('penezni-denik', 'Finance:journal');
		$router->addRoute('dph', 'Vat:default');
		$router->addRoute('penezni-denik/export/<format csv|pdf>', 'Finance:export');
		$router->addRoute('banka', 'Bank:default');
		$router->addRoute('banka/importy', 'Bank:imports');
		$router->addRoute('banka/<id \d+>', 'Bank:detail');

		// migrace dat z jiného systému (jednorázově, mimo hlavní menu)
		$router->addRoute('migrace', 'Import:default');

		$router->addRoute('nastaveni/firma', 'Settings:company');
		$router->addRoute('nastaveni/firma/logo', 'Settings:logo');
		$router->addRoute('nastaveni/firma/dph/<id \d+>', 'Settings:vatRegistration');
		$router->addRoute('nastaveni/firma/dph/nova', 'Settings:vatRegistration');
		$router->addRoute('nastaveni/ucty', 'Settings:bankAccounts');
		$router->addRoute('nastaveni/ucty/<id \d+>', 'Settings:bankAccount');
		$router->addRoute('nastaveni/ucty/novy', 'Settings:bankAccount');
		$router->addRoute('nastaveni/jednotky', 'Settings:units');
		$router->addRoute('nastaveni/jednotky/<id \d+>', 'Settings:unit');
		$router->addRoute('nastaveni/jednotky/nova', 'Settings:unit');
		$router->addRoute('nastaveni/zpusoby-uhrady', 'Settings:paymentMethods');
		$router->addRoute('nastaveni/zpusoby-uhrady/<id \d+>', 'Settings:paymentMethod');
		$router->addRoute('nastaveni/zpusoby-uhrady/novy', 'Settings:paymentMethod');
		$router->addRoute('nastaveni/kategorie', 'Settings:categories');
		$router->addRoute('nastaveni/kategorie/<id \d+>', 'Settings:category');
		$router->addRoute('nastaveni/kategorie/nova', 'Settings:category');
		$router->addRoute('nastaveni/pravidla', 'Settings:rules');
		$router->addRoute('nastaveni/pravidla/<id \d+>', 'Settings:rule');
		$router->addRoute('nastaveni/pravidla/nove', 'Settings:rule');
		$router->addRoute('nastaveni/rady', 'Settings:numberSeries');
		$router->addRoute('nastaveni/rady/<id \d+>', 'Settings:series');
		$router->addRoute('nastaveni/rady/nova', 'Settings:series');
		$router->addRoute('nastaveni/emaily', 'Settings:mail');
		$router->addRoute('nastaveni/emaily/<type [a-z_]+>', 'Settings:mailTemplate');

		$router->addRoute('ucet', 'Account:default');
		$router->addRoute('ucet/aplikace', 'Account:applications');
		$router->addRoute('ucet/aplikace/<id \d+>', 'Account:application');
		$router->addRoute('ucet/aplikace/nova', 'Account:application');
		$router->addRoute('ucet/opravneni', 'Account:grants');
		$router->addRoute('ucet/zabezpeceni', 'Account:security');

		$router->addRoute('', 'Dashboard:default');
		$router->addRoute('<presenter>/<action>[/<id>]', 'Dashboard:default');
		return $router;
	}
}
