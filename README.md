# habittos

Monolito Laravel 13 com Livewire 4, Alpine.js, Blade e CSS próprio, em português. Organização financeira em ambientes privados ou compartilhados, com base para outros módulos da vida.

## Executar localmente

Requisitos: PHP 8.3+, Composer, extensões usuais do Laravel e PDO SQLite (ou driver do banco escolhido). Node.js 22+ é opcional, usado apenas para formatar o frontend. A aplicação não depende de CDN, fontes externas ou build JavaScript.

```bash
composer run setup
composer run dev
```

Abra http://localhost:8000 e crie uma conta. O cadastro cria apenas a conta. No primeiro acesso, o onboarding obrigatório em `/primeiro-ambiente` pede o nome do ambiente e oferece capa opcional com ajuste do enquadramento. O ambiente e as categorias iniciais só são criados ao confirmar o formulário. Enquanto não houver um ambiente próprio ou compartilhado, as rotas internas redirecionam para esse onboarding; sair da conta continua disponível. Ao concluir, o novo ambiente é selecionado e a Home é aberta. O banco padrão é SQLite; para usar MySQL ou PostgreSQL, configure `DB_*` no `.env` antes das migrations. Nunca versione `.env` ou o banco local.

Em uma instalação já configurada, use `composer install` e `php artisan migrate`. Gere a chave somente na primeira instalação; trocar `APP_KEY` invalida dados criptografados e sessões existentes.

## O que está disponível

- Cadastro, login, logout, senhas com hash, CSRF, regeneração de sessão e limite de tentativas.
- Criação de ambientes e participação em vários ambientes pela mesma conta.
- Inclusão de contas existentes por e-mail, alteração de permissões e remoção de acesso. Não há envio de convites por e-mail nesta versão.
- Receitas, despesas e investimentos, com criação, edição, exclusão, data, categoria, observações, status de efetivação e marcador de compromisso fixo.
- Dashboard por mês, saldo realizado e projetado, despesas por categoria e acompanhamento semanal.
- Em “Lançamentos do mês”, o botão “Exportar relatório” baixa PDF com indicadores, despesas por categoria, saldos e observações ou CSV compatível com Excel em português (UTF-8, separador `;` e decimais com vírgula). Ambos respeitam o ciclo, a busca, as categorias e a permissão `finance.view` do ambiente. Os indicadores do PDF usam o recorte exportado, sem reserva; os saldos por lançamento preservam o ciclo completo, incluindo pendentes. O PDF é gerado localmente pelo Dompdf, instalado via Composer.
- Planejamento mensal de reserva e limite semanal, com categorias próprias por ambiente e separadas por tipo de registro (despesa, receita e investimento). No formulário de lançamento, o select mostra apenas as categorias do tipo escolhido, e o botão de engrenagem ao lado dele abre um popup para criar, renomear e excluir categorias de cada tipo. Excluir uma categoria não apaga lançamentos: eles ficam sem categoria.
- Metas financeiras anuais e mensais, com valor desejado e atualização manual de progresso.
- Interface própria com navegação Livewire, dropdown de ambientes com busca e teclado, criação em modal, estados de carregamento e layout responsivo.
- Configurações do ambiente com alteração do nome e exclusão exclusiva do proprietário mediante confirmação pelo nome.

Metas são planos pessoais independentes do financeiro. O menu reúne Dashboard, Metas anuais, mensais e semanais. As páginas de metas oferecem tabela e kanban com os mesmos filtros, criação e edição em popup e os campos da exportação do Notion. Consulte [METAS.md](documentation/METAS.md) para o contrato, vínculos opcionais e importação.

O menu **Notas** reúne Dashboard, Favoritos e Notas, com pastas e subpastas por ambiente. As notas têm apenas título, texto formatado e pasta opcional; criar dentro de uma pasta já preenche esse vínculo. Os favoritos são compartilhados por todos os membros do ambiente. Consulte [NOTAS.md](documentation/NOTAS.md) para as regras, navegação e permissões.

O módulo **Rotina diária** oferece uma grade de segunda a domingo, atividades por dia, sincronização manual da última semana anterior com atividades em semanas vazias e checks independentes por semana. As semanas anteriores permanecem disponíveis para consulta; a navegação segue o padrão semanal das metas. Consulte [ROTINA.md](documentation/ROTINA.md) para sincronização, histórico e permissões.

O módulo **Estudos**, abaixo de Metas no sidebar, reúne roadmaps em quadro visual livre com etapas conectadas, posicionamento persistente, zoom, anotações e tópicos ordenáveis, sessões de estudo, biblioteca de links e anexos privados e um dashboard para retomar o aprendizado. Todos os dados e indicadores pertencem ao ambiente, com as permissões `studies.view` e `studies.manage`. Consulte [ESTUDOS.md](documentation/ESTUDOS.md) para o funcionamento e os limites desta versão.

A integração opcional com o **Telegram** registra despesas, receitas e investimentos por mensagem, como `45,90 almoço`, com botões para corrigir ou desfazer. Consulte [TELEGRAM.md](documentation/TELEGRAM.md) para as mensagens aceitas, a configuração do bot e a segurança.


## Acessos

Todos os registros de domínio pertencem a um `Workspace`. O usuário tem acesso por meio da associação `user_workspace`. Não existe ambiente global nem acesso implícito aos ambientes de outra pessoa.

O proprietário tem acesso completo e não pode ser removido ou ter suas permissões reduzidas. Ele pode delegar administração por meio de `members.manage`. Um administrador delegado pode adicionar e gerenciar membros comuns, mas apenas o proprietário pode conceder administração, alterar administradores ou removê-los. Não há transferência de propriedade nesta versão.

| Permissão | Ação |
| --- | --- |
| `finance.view` | Ver dashboard e lançamentos |
| `finance.create` | Criar lançamentos |
| `finance.update` | Editar lançamentos |
| `finance.delete` | Excluir lançamentos |
| `budget.manage` | Alterar planejamento e gerenciar categorias |
| `goals.view` | Ver metas |
| `goals.manage` | Criar metas, atualizar progresso e excluir |
| `members.manage` | Gerenciar acessos de membros comuns |

As permissões são independentes. Para alguém consultar e editar finanças, conceda tanto `finance.view` quanto `finance.update`. Para administrar metas, normalmente conceda `goals.view` e `goals.manage`. As telas ocultam ações não permitidas, e o middleware também bloqueia requisições diretas.

A autorização consulta a associação em cada requisição. Retirar uma permissão tem efeito na próxima requisição, inclusive em sessões já abertas. Um ambiente inacessível retorna 404; um membro sem a permissão necessária recebe 403. IDs de lançamentos, categorias e metas são validados dentro do ambiente da URL.

## Regras financeiras

Valores são armazenados em **centavos inteiros**. Formulários usam números com até duas casas decimais, convertidos sem multiplicação por ponto flutuante. A apresentação usa reais, vírgula decimal e ponto de milhar.

A data de referência determina o mês do lançamento. Não há uma segunda data de liquidação nesta versão: ao marcar um lançamento como efetivado, o saldo realizado muda no mês de referência original.

| Indicador | Cálculo no mês selecionado |
| --- | --- |
| Receitas | Todas as receitas, recebidas ou pendentes |
| Despesas | Todas as despesas, pagas ou pendentes |
| Investimentos totais | Soma de todos os investimentos do ambiente, de todos os meses: aportes positivos menos retiradas negativas, incluindo pendentes |
| Saldo disponível (indicador principal) | Receitas recebidas − despesas pagas − aportes efetivados + retiradas efetivadas − reserva separada |
| Saldo projetado | Todas as receitas − todas as despesas − aportes + retiradas − reserva planejada |
| Saídas pendentes | Despesas ainda não efetivadas |
| Compromissos fixos | Despesas marcadas como fixas |
| Despesas semanais | Despesas variáveis com “Contar no gasto semanal” marcado, efetivadas ou pendentes, agrupadas pela data |

O indicador principal é o saldo disponível, que desconta a reserva do resultado efetivado do mês. Receitas pendentes não aumentam esse valor, e saídas pendentes só entram na projeção. A reserva é tratada como dinheiro separado e indisponível para gastos. O cálculo ainda é baseado nos registros do mês, sem conciliação bancária ou acumulação entre meses. Não há contas bancárias nem saldo inicial nesta versão. A reserva é descontada do saldo disponível e da projeção, mas não cria um lançamento de investimento automaticamente. Os investimentos são um grupo independente, com aportes positivos e retiradas negativas, sem entrar nos totais de receita ou despesa. No ciclo selecionado, aportes efetivados reduzem o saldo disponível e retiradas efetivadas o aumentam. O saldo projetado e o saldo acumulado dos lançamentos também consideram os investimentos pendentes. Movimentos de outros ciclos não alteram esses saldos. A reserva planejada continua sendo descontada separadamente.

O ciclo sempre tem quatro faixas semanais contadas a partir do início configurado: as três primeiras têm sete dias e a quarta cobre o restante. Ciclos de transição com menos de 21 dias usam faixas menores, sem sobreposição; faixas sem dias são identificadas no gráfico. O limite mensal é o orçamento para gastos variáveis: todas as receitas menos despesas fixas, despesas parceladas, despesas com “Contar no gasto semanal” desmarcado, aportes líquidos de retiradas do período e reserva planejada, incluindo registros pendentes. Uma mesma despesa é descontada uma única vez, mesmo quando tem mais de uma dessas marcações. As parcelas continuam respeitando o checkbox independente de gasto semanal para participar das semanas. O limite por semana é esse orçamento dividido por 4 e não diminui com os gastos variáveis. O limite ajustado considera somente o excesso de despesas variáveis sobre o limite semanal base em cada semana já encerrada. A soma desses excessos é distribuída pelas semanas restantes, incluindo a atual, e descontada do limite semanal base. Gastos da semana atual ou de semanas futuras não alteram o ajustado; economias de semanas anteriores não compensam excessos. Exemplo: limite semanal de R$ 400, com R$ 400 gastos na semana 1 e R$ 600 na semana 2, resulta em R$ 300 por semana a partir da semana 3 (R$ 400 − R$ 200 ÷ 2). Os dois limites ficam juntos no rodapé do gráfico. No ciclo vigente, o mesmo bloco mostra discretamente “Restante nesta semana”: limite ajustado menos despesas variáveis da semana atual, incluindo pendentes. O valor fica negativo e destacado se o limite for ultrapassado; esse gasto não altera o limite ajustado durante a semana. Ciclos passados e futuros não mostram esse restante. As divisões são feitas em centavos e arredondadas para baixo; saldos negativos resultam em limite zero. Ciclos futuros começam com quatro semanas disponíveis e ciclos encerrados mostram “Mês encerrado” no limite ajustado. A semana vigente considera as datas do ciclo, inclusive quando ele atravessa o mês do calendário. Investimentos são contabilizados separadamente: aportes reduzem e retiradas aumentam os saldos e o orçamento mensal do ciclo. O limite por semana e o ajustado usam essa base atualizada, incluindo investimentos pendentes. Os investimentos não entram no gasto semanal nem nos totais de receitas e despesas.

Metas têm progresso manual, independente dos lançamentos. A meta pode ultrapassar 100%; a barra visual termina em 100%, mas o valor integral fica registrado. A criação de uma meta mensal exige o mês.

## Sincronização de fixos e parcelados e ciclo financeiro

A navegação entre meses, a troca de ambiente e o cadastro do primeiro lançamento não copiam registros automaticamente. No bloco do mês de referência, o botão “Sincronizar com o mês anterior” aparece somente quando o ciclo selecionado não possui nenhum lançamento, incluindo receitas, despesas e investimentos, fixos ou variáveis, pagos ou pendentes. É necessário ter `finance.view`, `finance.create` e `budget.manage`, pois a ação cria lançamentos e configura o período financeiro. O mesmo bloco é compartilhado por todas as seções financeiras.

O botão abre um diálogo com início e fim do ciclo e as ações Cancelar e Confirmar sincronização. Abrir ou cancelar o diálogo não grava dados. A confirmação salva o período e copia receitas e despesas fixas e despesas marcadas como parceladas do ciclo imediatamente anterior, do mesmo ambiente, preservando descrição, tipo, valor, categoria, observações e os marcadores de fixo, parcelado e participação no gasto semanal. Todos os registros copiados recebem a data de início escolhida, com status pendente, independentemente do status no mês de origem. Um lançamento marcado como fixo e parcelado é copiado uma única vez. Investimentos e lançamentos sem esses marcadores não são copiados. Se não houver registros elegíveis no ciclo anterior, o período ainda é salvo e a interface informa que não há registros para copiar.

O início deve pertencer ao mês de referência. O fim é inclusivo e pode ir do último dia desse mês até a véspera do último dia do mês seguinte, mantendo um ciclo seguinte válido. O ciclo anterior termina na véspera do início informado e o próximo começa no dia seguinte ao fim informado. As fronteiras são persistidas nos respectivos `starts_on` dos orçamentos; não há duplicação do fim em outra coluna. Por exemplo: novembro de 2026 com início em 05/11 e fim em 03/12 cobre ambas as datas e faz dezembro começar em 04/12. Os valores financeiros dos orçamentos vizinhos são preservados.

O lápis ao lado do período permite editar as mesmas duas datas, exigindo `budget.manage`. Editar o período não altera as datas dos lançamentos existentes, mas redefine os ciclos em que aparecem. Reservas continuam vinculadas ao mês de referência; o investimento acumulado é calculado sobre todo o histórico do ambiente. Metas anuais e mensais mantêm os próprios períodos.

A sincronização revalida no servidor a ausência de lançamentos tanto no ciclo atual quanto no período proposto, impedindo contornar a restrição ao mudar as datas. Cópia e configuração do ciclo usam uma única transação; sincronizações e salvamentos de lançamentos bloqueiam o mesmo ambiente para serializar alterações concorrentes. Depois da cópia, o botão desaparece e uma nova tentativa é rejeitada. O marcador histórico em `financial_months` não bloqueia um ciclo que esteja de fato vazio: se todos os lançamentos forem excluídos, uma nova sincronização explícita é permitida. Meses anteriores nunca são alterados pela edição ou exclusão das cópias.

O endpoint HTTP `POST /ambientes/{workspace}/financeiro/abrir-mes` também executa a sincronização explícita, exige as mesmas permissões e CSRF e recebe `month` (AAAA-MM), `cycleStartInput` e `cycleEndInput` (AAAA-MM-DD). A interface usa a ação Livewire correspondente e mantém a seção financeira e o mês selecionados.

## Referência da planilha

Foi analisada a estrutura das 12 abas mensais da planilha fornecida, iniciando em outubro de 2026, com leitura detalhada do primeiro mês. Os dados pessoais não foram copiados para código, seeds ou banco do sistema.

| Organização original | Implementação inicial |
| --- | --- |
| Renda base e extra | Lançamentos de receita com descrição livre |
| Compromissos fixos, pago e observação | Despesas com marcador de fixo, status e observações |
| Distribuição mensal e reserva | Planejamento mensal de reserva |
| Disponível e gasto por semana | Limite semanal e despesas por faixa de dias |
| Categorias nas colunas | Categorias configuráveis por ambiente |
| Total investido | Lançamentos de investimento |
| Saldo final | Saldo projetado com regras explícitas acima |
| Valores e anotações de cartão | Sem submódulo de cartões nesta etapa |

A planilha contém registros sem data e anotações de cartão que misturam limites, gastos e ajustes. Por isso esta etapa não faz uma importação automática nem presume datas ou saldos dessas anotações.

## Organização do código

- `routes/web.php`: rotas, autenticação e permissões por operação.
- `app/Enums/Permission.php`: catálogo central de permissões.
- `app/Http/Middleware/WorkspaceAccess.php`: isolamento e autorização de ambiente.
- `app/Http/Controllers`: fluxos web de autenticação, ambientes, financeiro e metas.
- `app/Http/Requests/EntryRequest.php`: validação e preparação dos lançamentos.
- `app/Services/CreateWorkspace.php`: criação transacional do ambiente e das categorias.
- `app/Services/OpenFinancialMonth.php`: sincronização transacional dos fixos e parcelados para ciclos vazios, com início e fim informados.
- `app/Services/FinancialSummary.php`: cálculo dos indicadores financeiros.
- `app/Services/Money.php`: conversão e apresentação de valores.
- `app/Models`: modelos Eloquent e relacionamentos.
- `app/Livewire`: componentes de ambiente, configurações, dashboard financeiro, formulário de lançamentos, metas e pessoas.
- `resources/views/livewire`: views dos componentes. `resources/views/layout.blade.php`: estrutura da aplicação.
- `public/css/app.css`: fundamentos de layout; `public/css/interface.css`: identidade visual e componentes; `public/js/app.js`: comportamento global mínimo.
- `app/Services/SelectWorkspace.php`, `SaveEntry.php` e `EntryRules.php`: seleção, persistência e validação compartilhadas pelos componentes e endpoints HTTP.
- `database/migrations`: estrutura e restrições do banco.
- `tests/Feature/HabittosTest.php`: testes de segurança, fluxos e cálculos.

Para um novo módulo, vincule seus registros a `workspace_id`, acrescente as permissões ao enum, proteja suas rotas e consulte os registros pela relação do ambiente. Evite buscar um registro globalmente por ID antes de verificar seu ambiente. As rotas web permanecem com proteção CSRF padrão do Laravel.

## Testes e formatação

```bash
composer test
vendor/bin/pint --test
npm ci
npm run format:check
```

Para aplicar formatação: `vendor/bin/pint` e `npm run format`. CSS e JavaScript usam Prettier; os templates Blade usam indentação de quatro espaços; PHP segue o preset Laravel do Pint.

Os testes usam SQLite em memória e não alteram o banco local. Cobrem cadastro, autenticação, isolamento de ambientes e registros, permissões de leitura/escrita, revogação de acesso, proteção do proprietário, restrições de administração, validação de valores, CRUD, metas e cálculo financeiro incluindo o último dia do mês.

## Dados fictícios opcionais

```bash
php artisan db:seed --class=DemoSeeder
```

Disponível apenas com `APP_ENV=local`. Cria `demo@habittos.test` com uma senha aleatória exibida uma vez no terminal, um ambiente e registros fictícios no mês atual. Não substitui nem copia os dados da planilha. Se a conta já existir, o comando não altera nada. O seeder padrão não cria dados.

## Limites desta primeira etapa e evolução

Ainda não há importação XLSX, recorrências além da cópia mensal de fixos e parcelados, controle da quantidade de parcelas, cartões/faturas, transferências, contas bancárias, exportação, trilha de auditoria, convite por e-mail, verificação de e-mail ou recuperação de senha. Metas não financeiras e hábitos também ficam para a evolução dos módulos.

A exclusão de lançamentos e metas é definitiva após a confirmação da interface. A exclusão de um ambiente exige que o proprietário digite o nome exato na área de configurações e remove os dados vinculados por cascata. As contas dos participantes e os outros ambientes permanecem. Não há exclusão de contas nesta versão. Para produção, configure HTTPS, banco persistente, backups com restauração testada, `APP_DEBUG=false`, credenciais de ambiente próprias e políticas de sessão adequadas. A aplicação foi validada localmente; não foi publicada nem integrada a bancos ou provedores financeiros.

## Interface e interações

A navegação entre páginas usa `wire:navigate`. O framework atualiza o conteúdo e a URL sem um carregamento completo. Livewire entrega Alpine.js junto de seus assets locais; não adicione outra instância de Alpine nem uma dependência de CDN. Não há Bootstrap no projeto.

A identidade visual usa índigo como cor principal, navegação em azul profundo e superfícies claras. Os estilos estão separados entre fundamentos (`app.css`) e identidade/componentes (`interface.css`). O carregamento de ações, as mensagens de resultado e os estados vazios fazem parte dos componentes.

O botão no cabeçalho alterna entre modo claro e escuro, inclusive no celular. Ele aparece apenas na área autenticada, incluindo o onboarding. A preferência é salva no `localStorage` com a chave `habittos.theme`, aplicada antes da exibição da página e preservada nas navegações Livewire. Sem preferência salva, o tema inicial é escuro. Alterações são sincronizadas entre abas; se o navegador bloquear o armazenamento, a troca continua funcionando durante a navegação atual. A paleta escura e o botão ficam em `public/css/theme.css`, e o comportamento em `public/js/theme.js`.

### Home

A página inicial é `/home`, destino padrão após login e cadastro. `/` e o antigo GET `/ambientes` redirecionam para `/home`. As rotas de criação, seleção e recursos dos ambientes continuam em `/ambientes`.

O menu principal Dashboard abre `/home`, que mostra uma saudação pelo horário de `America/Fortaleza`: bom dia das 05h às 11h59, boa tarde das 12h às 17h59 e boa noite nos demais horários. O indicador de investimentos acumulados soma todos os lançamentos de investimento do ambiente ativo, de todos os meses e status: valores positivos representam aportes e valores negativos representam retiradas. Sem investimentos, o total é zero. O valor exige `finance.view` e não mistura ambientes. Há três cartões genéricos reservados para indicadores futuros. A resolução do ambiente ativo é compartilhada entre a home e o layout por `SelectWorkspace::current`, revalidando a participação.

### Ambientes

A criação de ambiente aceita uma capa opcional em JPG, PNG ou WebP, com até 5 MB, tanto no diálogo quanto no endpoint HTTP (`cover`, multipart). Na Home, a capa aparece no topo, antes da saudação e dos indicadores, de ponta a ponta da área principal, com altura responsiva e preenchimento proporcional (`object-fit: cover`). Sem capa, os indicadores seguem abaixo da saudação. Em Configurações → Capa do ambiente, o proprietário pode enviar uma nova imagem ou remover a atual. Os arquivos ficam no armazenamento privado e são entregues somente a membros autenticados em `GET /ambientes/{workspace}/capa`. A troca remove o arquivo anterior após salvar a nova referência; remover ou excluir o ambiente também limpa o arquivo. Ao selecionar uma imagem no formulário de criação ou nas configurações, o diálogo de enquadramento abre automaticamente. Arraste com mouse ou toque, use as setas ou centralize e confirme em “Usar enquadramento”. Isso atualiza somente a prévia, na mesma proporção da Home. O arquivo e a posição são gravados juntos apenas ao criar o ambiente ou salvar a capa. Cancelar ou Escape descarta a seleção, preservando a capa já salva. Cada nova seleção pede um novo enquadramento; não há botão separado na Home ou nas configurações.

O antigo menu/listagem de ambientes foi removido da navegação. O dropdown da barra lateral permite buscar e trocar ambientes, exibe a seleção atual e funciona por teclado. O botão + ao lado abre o modal de criação. Criar um ambiente já abre seu financeiro. A página inicial oferece orientação sem duplicar a lista de ambientes.

A troca lista somente ambientes autorizados e revalida a participação no servidor. Ela preserva o módulo atual e o mês/ano do financeiro, ou abre outro módulo permitido no destino. Se nenhum estiver liberado, retorna ao início. A seleção fica na sessão; abrir uma URL autorizada atualiza o ambiente ativo. Acesso removido provoca retorno a um ambiente disponível. Usuários com somente leitura não inicializam meses ao trocar.

### Financeiro

O menu Financeiro expande seis submenus: Dashboard, Receitas fixas, Gastos fixos, Despesas parceladas, Investimentos e Lançamentos do mês. Cada tela tem URL própria e mantém o mês selecionado; trocar de ambiente preserva também a seção financeira, respeitando as permissões. Todas usam `FinanceDashboard`, que centraliza carregamento, navegação mensal e ações autorizadas, com seções definidas em `FinanceSection`.

A tabela de lançamentos (`finance/entries-table.blade.php`) é compartilhada entre Lançamentos do mês, Investimentos e Despesas parceladas. A seção Investimentos (`/ambientes/{workspace}/financeiro/investimentos`) exibe somente aportes do ciclo selecionado, com edição, exclusão e alternância de status conforme as permissões. Receitas e gastos fixos reutilizam `finance/fixed-entries.blade.php` nas telas dedicadas e no dashboard. O dashboard mantém os indicadores, o planejamento e os fixos, e apresenta as despesas por categoria com gráfico de pizza e legenda de valores e percentuais. O componente `category-pie` usa os mesmos totais por categoria do resumo financeiro, sem biblioteca externa ou consultas próprias, e mostra um estado vazio quando não há despesas.

A seção **Despesas parceladas** (`/ambientes/{workspace}/financeiro/despesas-parceladas`) lista apenas despesas marcadas como “Parcelado” no ciclo selecionado. O checkbox aparece no Avançado logo abaixo de “Lançamento fixo mensal”, somente para despesas. Criar um lançamento nessa seção já seleciona despesa e marca “Parcelado”. Não há quantidade de parcelas, numeração ou encerramento automático: a sincronização continuará copiando o registro enquanto ele estiver marcado no ciclo anterior. Para interromper as próximas cópias, desmarque “Parcelado” no último ciclo; se também estiver marcado como fixo, remova esse marcador para interromper a recorrência. “Contar no gasto semanal” permanece independente, respeitando a exclusão já existente das despesas fixas.

Cada semana do gráfico é um botão que abre um modal com os lançamentos que compõem exatamente seu total: descrição, categoria, data, status, valor e total da semana. A consulta usa as mesmas despesas do gráfico, incluindo pendentes e parcelas marcadas para contar no semanal, sem despesas fixas ou desmarcadas. O modal respeita o ciclo e o ambiente, funciona com permissão de visualização, mostra estado vazio e fecha ao trocar o mês.

O dashboard é um componente Livewire: navegação de mês/ano, planejamento, criação de categorias, exclusão e alternância de status atualizam os dados na mesma página. O período aparece na URL e é informado ao seletor de ambientes. Receitas e despesas fixas e despesas parceladas são copiadas apenas pela sincronização confirmada em um ciclo vazio, mantendo a independência entre meses.

O formulário de lançamento usa Livewire, validação de campos, estado de salvamento e seleção visual entre receita, despesa e investimento. A validação e a persistência são compartilhadas com os endpoints HTTP existentes. Criação e edição abrem um diálogo na listagem atual, sem tela separada. O tipo (Despesa, Receita ou Investimento) fica sempre visível, fora de “Avançado”, com Despesa selecionada por padrão na criação. “Salvar” fecha o diálogo e atualiza a tabela e os indicadores, preservando a seção e o mês selecionados; “Salvar e lançar outro” atualiza os dados e mantém o diálogo aberto, limpa os campos e devolve o foco à descrição. Erros de validação preservam os valores preenchidos. A edição mantém apenas o salvamento que fecha o diálogo. Cancelar ou pressionar Escape fecha o diálogo sem salvar. Não há gravação automática de rascunhos.

Metas e pessoas também usam componentes Livewire. Criar e editar metas em popup, mover seu status no kanban, excluir metas, conceder acesso e editar permissões atualizam as telas sem carregamento completo. As ações de domínio são compartilhadas com os endpoints HTTP tradicionais para manter uma única regra de negócio.

### Configurações e exclusão

Configurações mostra os dados do ambiente. Somente o proprietário pode renomear ou excluir, inclusive nas ações Livewire chamadas diretamente. O modal de exclusão explica os dados que serão removidos e exige o nome exato. Exclusão é definitiva e transacional; não execute em dados reais para testar a interface.

Cada componente revalida autenticação, participação e permissão em suas ações. IDs de ambiente e registros são propriedades `#[Locked]`; parâmetros recebidos em ações sempre passam por consultas limitadas ao ambiente. Isso é necessário porque o endpoint de atualização Livewire é diferente da rota inicial da página.

## Receitas fixas, despesas fixas e saldo investido

O financeiro mostra receitas fixas e gastos fixos em seções de largura inteira, uma abaixo da outra, com totais e status separados. As listas têm altura máxima de 360 px e rolagem interna, mantendo os títulos e totais visíveis. A área de rolagem também pode ser acessada pelo teclado. Para registrar salário, escolha Receita e marque “Lançamento fixo mensal”. A sincronização confirmada copia receitas e despesas fixas como pendentes para um ciclo vazio, usando a data inicial informada e preservando os registros anteriores. Investimentos não são copiados pelo marcador de fixo.

O investimento acumulado é sempre calculado pela soma dos lançamentos de investimento de todo o histórico do ambiente, sem filtro de mês. O mesmo cálculo atende a home e o dashboard financeiro; o cartão também mostra a movimentação líquida do ciclo selecionado. Editar ou excluir um investimento atualiza o total na próxima consulta. Valores negativos representam retiradas, inclusive valores menores que um real; zero é rejeitado. Receitas e despesas continuam exigindo valores positivos. Aportes e retiradas do ciclo afetam os saldos de caixa: aportes reduzem e retiradas aumentam. O disponível considera somente os efetivados; a projeção e o saldo por lançamento incluem pendentes. Os aportes líquidos de retiradas do ciclo também são descontados do limite mensal, incluindo pendentes, e os limites semanais acompanham essa base. Os totais de receitas e despesas permanecem separados. Na tabela de lançamentos, aportes aparecem como saída e retiradas como entrada; na tela de investimentos, os sinais representam entrada e saída do patrimônio investido. O antigo saldo manual em `budgets.investment_balance_cents` permanece apenas como dado histórico, sem leitura ou escrita pela aplicação; não existe campo para informar ou persistir o total calculado.

Uma carga pontual da planilha pode usar datas provisórias quando a origem não possui datas completas. Nesses casos, a origem e o critério ficam nas observações de cada lançamento. Valores consolidados e seus detalhes não devem ser importados como saídas simultaneamente. Relatórios e cópias privadas de segurança ficam em `storage/app/private/imports`, ignorado pelo Git. Não há importador XLSX genérico na interface.

## Indicadores de planejamento

A seção “Planos para o mês” mostra limite mensal e reserva planejada. O lápis permite editar a reserva, com Salvar e Cancelar; Escape cancela. A ação grava apenas aquele valor no ambiente e mês selecionados. Trocar de período descarta a edição ainda não salva. A permissão `budget.manage` é exigida no servidor e controla a exibição do lápis. Investimentos totais não possuem edição manual: devem ser ajustados pelos lançamentos de aporte ou retirada.

Os limites mensal e semanal são automáticos e não possuem edição manual, inclusive no servidor. Os antigos valores cadastrados permanecem no banco para preservar dados históricos, mas não participam dos cálculos. A reserva permanece editável e descontada do saldo disponível. O investimento acumulado é calculado, e a ação de edição do antigo indicador manual é rejeitada.

## Formulário simplificado e valores monetários

Novo lançamento mostra descrição, valor e categoria. O painel “Avançado” reúne tipo, data, pagamento, recorrência e observações. Os padrões de criação são despesa, data de hoje no fuso da aplicação, pago, não fixo e observações nulas. Abrir o formulário a partir de outro mês não altera a data de hoje. A edição preserva os dados já existentes; observações vazias ou compostas apenas de espaços são salvas como null. Erros nos campos avançados abrem o painel para correção.

Todos os campos monetários usam `x-money-input`: lançamentos e indicadores do planejamento. A tela apresenta separador de milhar e vírgula decimal, enquanto o estado Livewire permanece decimal com ponto. O componente usa Alpine, suporta colar moeda com R$, preserva centavos e aplica a formatação completa ao sair do campo. O backend continua validando limites e precisão antes de converter para centavos inteiros. Os scripts locais de máscara são carregados antes do Livewire registrar o Alpine.

Os cadastros de lançamentos, metas, notas, pastas e atividades da rotina compartilham `x-create-form-actions` (`resources/views/components/create-form-actions.blade.php`). Novos formulários de cadastro devem reutilizá-lo, informando `save-action`, `another-action`, `editing`, `save-label` e `cancel-action` conforme necessário. O botão “Salvar e cadastrar novo” aparece apenas na criação: valida e grava com as mesmas permissões do salvamento normal e, somente após sucesso, limpa os dados, preserva o contexto da tela e deixa o próximo cadastro pronto com foco no primeiro campo. Erros mantêm o formulário preenchido. Formulários com editor de texto devem renovar sua chave (`formVersion`) para limpar também o estado visual; o backend deve rejeitar a ação de cadastrar outro durante a edição. Na rotina, `show-save=false` e `compact=true` reutilizam o botão abaixo do cadastro direto de cada dia.


Execute `npm test` para verificar a máscara, além de `composer test` para os fluxos e regras de persistência.

## Listas fixas e enums

Toda lista fechada de opções de domínio deve ter um enum específico em `app/Enums`. Formulários, filtros, validações e regras de negócio devem consumir o mesmo enum, sem recriar arrays de valores ou rótulos. Use `Rule::enum` para entradas fechadas e `cases()`, `values()` ou `options()` para montar opções. Os enums com rótulos compartilham `Concerns/HasOptions`. Valores persistidos e parâmetros de URL continuam escalares; use `->value` nessas fronteiras.

As metas usam `GoalCategory`, `GoalStatus`, `GoalPriority`, `GoalPeriod` e `GoalDisplay`; os lançamentos usam `EntryType`; indicadores financeiros usam `FinancialIndicator`; a seleção de ambientes usa `WorkspaceModule` junto aos enums de seções. Cores de status e hierarquia de períodos também pertencem aos respectivos enums. Permissões e seções já são enums específicos.

Listas que o usuário cadastra, como categorias financeiras e pastas de notas, continuam em tabelas por ambiente. As categorias financeiras iniciais são apenas sugestões para cadastro, não um catálogo fechado. Intervalos de datas, IDs, flags booleanas e listas técnicas de sanitização não são catálogos de opções de domínio.

## Confirmações de ações críticas

Exclusões e remoções usam um diálogo compartilhado com o nome do registro, consequências da ação e botão específico de confirmação. O mesmo componente atende à sincronização mensal, às alterações de acesso e à exclusão de ambiente com confirmação digitada. Consulte [CONFIRMACOES.md](documentation/CONFIRMACOES.md) para reutilizar o componente em novas ações.
