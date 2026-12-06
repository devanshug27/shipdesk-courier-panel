<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Services\ZohoInventory;

final class IntegrationController extends Controller
{
    public function zoho(Request $r, array $p): string
    {
        $c = ZohoInventory::config();
        return $this->view('setup/zoho', [
            'title' => 'Zoho Inventory', 'cfg' => $c, 'dcs' => array_keys(ZohoInventory::DC),
            'connected' => ZohoInventory::isConfigured(),
        ]);
    }

    public function zohoSave(Request $r, array $p): void
    {
        $old = ZohoInventory::config();
        $has = !empty($old['client_id']) || !empty($old['refresh_token']);
        if ($has && $r->post('creds_unlocked') !== '1') {
            flash('error', 'Credentials are locked. Click "Unlock to edit" first.');
            redirect('/setup/integrations/zoho');
        }
        $c = $old;
        $dc = $r->str('dc');
        $c['dc'] = isset(ZohoInventory::DC[$dc]) ? $dc : ($old['dc'] ?? 'in');
        $c['client_id'] = trim($r->str('client_id')) ?: ($old['client_id'] ?? '');
        $secret = trim((string) $r->post('client_secret', ''));
        $c['client_secret'] = $secret !== '' ? $secret : ($old['client_secret'] ?? '');
        $c['organization_id'] = trim($r->str('organization_id')) ?: ($old['organization_id'] ?? '');
        $code = trim((string) $r->post('grant_code', ''));
        try {
            if ($code !== '') {
                if ($c['client_id'] === '' || $c['client_secret'] === '') {
                    throw new \RuntimeException('Enter the Client ID and Client Secret along with the grant code.');
                }
                $c = ZohoInventory::exchangeGrantCode($c, $code);
            }
            if (!empty($c['refresh_token']) && empty($c['organization_id'])) {
                $orgs = ZohoInventory::organizations($c);
                if (count($orgs) === 1) {
                    $c['organization_id'] = (string) ($orgs[0]['organization_id'] ?? '');
                } elseif ($orgs) {
                    ZohoInventory::saveConfig($c);
                    flash('error', 'Several organizations found; enter the Organization ID: ' . implode(', ', array_map(
                        static fn($o) => ($o['name'] ?? '?') . ' = ' . ($o['organization_id'] ?? '?'),
                        $orgs
                    )));
                    redirect('/setup/integrations/zoho');
                }
            }
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
            redirect('/setup/integrations/zoho');
        }
        ZohoInventory::saveConfig($c);
        audit('integration.zoho', $has ? 'credentials=changed' : 'credentials=set');
        flash('success', ZohoInventory::isConfigured() ? 'Zoho Inventory connected and saved.' : 'Saved, but the connection is not complete yet (grant code / organization ID missing).');
        redirect('/setup/integrations/zoho');
    }

    public function zohoTest(Request $r, array $p): void
    {
        try {
            $orgs = ZohoInventory::organizations(ZohoInventory::config());
            flash($orgs ? 'success' : 'error', $orgs ? 'Connection OK. Organization: ' . ($orgs[0]['name'] ?? '?') : 'Connected, but no organization was returned (check the scopes).');
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/setup/integrations/zoho');
    }
}
