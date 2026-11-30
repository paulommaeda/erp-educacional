<?php
declare(strict_types=1);
namespace EducacionalERP\Presentation\Portal;

use EducacionalERP\Application\Microsoft365Welcome;
use EducacionalERP\Domain\{Input,RuleViolation,Store};

final class Microsoft365Access
{
    public static function render(Store $db):void
    {
        echo '<section class="ederp-card"><h1>Primeiro acesso ao Microsoft 365</h1>';
        try{
            $id=Input::id($_GET['m365_acesso']??null);
            $reveal=($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&isset($_POST['m365_revelar']);
            if($reveal){
                $nonce=is_string($_POST['_wpnonce']??null)?wp_unslash($_POST['_wpnonce']):'';
                if(!wp_verify_nonce($nonce,'ederp_m365_reveal_'.$id))throw new RuleViolation('A sessão do formulário expirou. Reabra o link e tente novamente.');
            }
            $view=(new Microsoft365Welcome($db))->view($id,$reveal);
            echo '<p>'.esc_html($view['aluno']).'</p><p><strong>E-mail institucional</strong><br>'.esc_html($view['email']).'</p>';
            if(isset($view['senha'])){
                echo '<p><strong>Senha temporária</strong><br><code>'.esc_html($view['senha']).'</code></p><p>Copie a senha e use-a no primeiro acesso. O Microsoft 365 solicitará uma nova senha.</p>';
            }elseif($view['disponivel']){
                echo '<p>A senha temporária só pode ser exibida uma vez. Copie-a antes de sair desta tela.</p><form method="post" action="'.esc_url(Microsoft365Welcome::url($id)).'">';
                wp_nonce_field('ederp_m365_reveal_'.$id,'_wpnonce',false);
                echo '<button type="submit" name="m365_revelar" value="1">Exibir senha temporária</button></form>';
            }else echo '<p>A senha inicial não está disponível. Se o aluno ainda precisar de acesso, solicite uma redefinição ao colégio.</p>';
            echo '<p><a href="'.esc_url(Microsoft365Welcome::OUTLOOK).'" target="_blank" rel="noopener noreferrer">Abrir Outlook</a></p>';
        }catch(RuleViolation $error){echo '<p role="alert">'.esc_html($error->getMessage()).'</p>';}
        echo '</section>';
    }
}
