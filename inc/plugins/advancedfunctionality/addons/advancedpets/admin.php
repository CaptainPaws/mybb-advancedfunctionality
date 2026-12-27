<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class AF_Admin_Advancedpets
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=advancedpets';

    public static function dispatch(string $action = ''): string
    {
        global $mybb;
        $uid = (int)($mybb->user['uid'] ?? 0);
        if ($uid < 1 || empty($mybb->usergroup['cancp']) || !is_super_admin($uid)) {
            return self::display('<p>AdvancedPets: super administrator access required.</p>');
        }
        require_once __DIR__.'/advancedpets.php';
        try {
            $collection = af_advancedpets_collection();
            if ($mybb->request_method === 'post') {
                verify_post_check($mybb->get_input('my_post_key'));
                $operation = 'admin:'.$uid.':'.$mybb->get_input('operation');
                $receipt = $collection->adminGrant($mybb->get_input('owner',MyBB::INPUT_INT),
                    trim($mybb->get_input('species')),$operation,$mybb->get_input('reason'));
                admin_redirect(self::URL.'&pet_id='.$receipt['pet_id']);
            }

            $id = $mybb->get_input('pet_id',MyBB::INPUT_INT);
            $owner = $mybb->get_input('owner',MyBB::INPUT_INT);
            $page = $collection->adminPage($owner,$mybb->get_input('after',MyBB::INPUT_INT));
            $pet = $id > 0 ? $collection->adminRead($id) : null;
        } catch (Throwable $error) {
            $code = $error->getMessage();
            return self::display('<p>'.(preg_match('/^PETS_[A-Z_]+$/D',$code) ? $code : 'PETS_STORAGE_UNAVAILABLE').'</p>');
        }

        $url = htmlspecialchars_uni(self::URL);
        $html = '<h2>AdvancedPets</h2><form method="get" action="index.php">'
            .'<input type="hidden" name="module" value="advancedfunctionality"><input type="hidden" name="af_view" value="advancedpets">'
            .'<label>Pet ID <input type="number" name="pet_id" min="1"></label> '
            .'<label>Owner UID <input type="number" name="owner" min="1"></label> <button type="submit">Search</button></form>';
        if ($pet) {
            $html .= '<h3>#'.$pet['pet_id'].' '.htmlspecialchars_uni($pet['name']).'</h3><p>Owner UID '.$pet['owner_uid']
                .' · '.$pet['hp'].' / '.$pet['max_hp'].' HP · '.htmlspecialchars_uni($pet['phase']).' · '
                .'<a href="../kb.php?type=arpg_pet&amp;key='.rawurlencode($pet['species']['key']).'">'.htmlspecialchars_uni($pet['species']['title']).'</a></p>';
            foreach (['reserve'=>'Battle reservation','history'=>'Owner receipts'] as $field=>$title) {
                $html .= '<details><summary>'.$title.'</summary><pre>'.htmlspecialchars_uni((string)json_encode($pet[$field],
                    JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)).'</pre></details>';
            }
        } elseif ($id > 0) {
            $html .= '<p>Pet unavailable.</p>';
        }

        $html .= '<ul>';
        foreach ($page['items'] as $row) {
            $html .= '<li><a href="'.$url.'&amp;pet_id='.$row['pet_id'].'">#'.$row['pet_id'].' '.htmlspecialchars_uni($row['name'])
                .'</a> · UID '.$row['owner_uid'].'</li>';
        }
        $html .= '</ul>';
        if ($page['next_after'] !== null) $html .= '<p><a href="'.$url.'&amp;owner='.$owner.'&amp;after='.$page['next_after'].'">Next page</a></p>';
        $html .= '<h3>Grant pet</h3><form method="post" action="'.$url.'">'
            .'<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
            .'<input type="hidden" name="operation" value="'.bin2hex(random_bytes(16)).'">'
            .'<label>Owner UID <input type="number" min="1" name="owner" required></label> '
            .'<label>KB species key <input name="species" maxlength="191" required></label> '
            .'<label>Reason <input name="reason" maxlength="255" required></label> <button type="submit">Grant</button></form>';
        return self::display($html);
    }

    private static function display(string $html): string
    {
        echo $html;
        return $html;
    }
}
