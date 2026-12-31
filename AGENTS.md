# Entrega de versões do ERP Educacional

O WordPress consulta a `main` de `paulommaeda/erp-educacional` por meio de `src/Infrastructure/WordPress/Updates.php`. Trate essa branch como canal de distribuição em produção.

- Trabalhe em uma branch separada para cada etapa e abra um pull request para revisão. Não envie commits diretamente à `main` nem habilite merge automático.
- Aguarde a aprovação explícita de Paulo para publicar cada versão e para incorporar alterações à `main`. A autorização vale somente para o conteúdo revisado. Uma nova alteração exige nova revisão. Testes aprovados não autorizam a publicação.
- Para uma proposta em revisão, preserve a versão. Quando for solicitado preparar uma versão, atualize `Version`, `EDERP_VERSION`, `Stable tag`, changelog e README na branch antes da aprovação final. A versão distribuída deve ser superior à instalada.
- Execute as verificações específicas da alteração e acompanhe a **Validação do ERP** do GitHub. Informe resultados, verificações que dependem de WordPress/MySQL, riscos e como reverter. Não trate testes omitidos como aprovados. Use apenas dados fictícios em ambientes descartáveis.
- Antes de migrar dados em produção, valide backup e restauração em homologação. Não altere os salts do WordPress. Exclusão de fotos, documentos ou dados exige confirmação específica.
- Preserve o atualizador, a branch de distribuição, o slug e a pasta `erp-educacional`. Após uma publicação autorizada, confira remotamente os três números de versão e informe como consultar **Plugins → ERP Educacional → Verificar atualizações**. Instalar no site é uma ação separada.
- Siga o procedimento de revisão e recuperação em [docs/GITHUB.md](docs/GITHUB.md).
