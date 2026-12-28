# Lançamentos pelo Telegram

Cada pessoa conecta a própria conta a um bot e registra despesas, receitas e investimentos por mensagem. O lançamento é gravado na hora, e a resposta traz botões para corrigir ou desfazer.

## Mensagens

| Mensagem | Resultado |
| --- | --- |
| `45,90 almoço` | Despesa de hoje, paga |
| `mercado 230 ontem` | Despesa com data de ontem |
| `80 farmácia #saúde` | Despesa na categoria Saúde |
| `+3500 salário` ou `recebi 3500 salário` | Receita |
| `inv 200 reserva` | Aporte; `inv -200 resgate` registra uma retirada |
| `150 luz 10/01 pendente` | Despesa em 10/01, não efetivada |

- **Data:** hoje por padrão. Aceita `hoje`, `ontem`, `anteontem`, `10/01` e `10/01/2027`. Sem o ano, vale a data mais próxima: em dezembro, `10/01` é do ano seguinte.
- **Valor:** aceita `45,90`, `45.90`, `1.234,56` e `R$ 45`. Com mais de um número, vale o único escrito com R$, sinal ou vírgula, como em `2 pizzas R$80`; se nenhum ou vários se destacarem, o bot pede para esclarecer.
- **Informação faltando:** o bot pergunta o valor ou a descrição e usa a próxima mensagem como resposta. A pergunta vale por 60 minutos e é descartada se chegar outro lançamento.

Comandos: `/ultimos`, `/ambiente`, `/ajuda` e `/desconectar`.

## Categoria

A busca considera só as categorias do ambiente e do tipo do lançamento, e para na primeira regra que funcionar:

1. `#categoria` na mensagem, sem diferenciar acentos. Aceita abreviação quando só uma categoria combina. Se não encontrar, grava sem categoria e avisa.
2. Lançamento anterior com a mesma descrição. Vale o alterado por último, então uma correção passa a valer para os próximos.
3. Nome de uma única categoria escrito na descrição.
4. Primeira palavra relevante da descrição, se pelo menos 80% dos lançamentos com ela usarem a mesma categoria.

Sem resultado, o lançamento fica sem categoria e as opções aparecem em botões. O histórico inclui os lançamentos feitos pela tela, limitado aos 500 alterados mais recentemente.

## Fluxos

### Conectar a conta

Acontece uma vez por pessoa.

```mermaid
sequenceDiagram
    actor U as Usuário
    participant H as Habittos
    participant T as Telegram
    U->>H: Configurações, "Conectar Telegram"
    H->>H: Gera código de uso único (10 min)
    H-->>U: Link t.me/bot?start=código
    U->>T: Abre o link e toca em Iniciar
    T->>H: /start código + chat_id
    H->>H: Valida, consome o código e salva o vínculo
    H-->>U: "Conectado. Lançamentos vão para o ambiente Casa"
```

### Registrar um lançamento

```mermaid
flowchart TD
    A[Mensagem no Telegram] --> B{Origem válida e<br/>mensagem inédita?}
    B -- Não --> X[Ignora]
    B -- Sim --> C{Chat vinculado?}
    C -- Não --> D[Explica como conectar]
    C -- Sim --> E[Interpreta o texto]
    E --> F{Cartão ou parcelas?}
    F -- Sim --> G[Avisa e só grava<br/>se a pessoa confirmar]
    F -- Não --> H{Valor e descrição claros?}
    H -- Não --> I[Pergunta o que faltou]
    I --> A
    H -- Sim --> J[Valida com EntryRules<br/>e grava com SaveEntry]
    J --> K[Responde com resumo e botões]
    K --> L{Toque em botão?}
    L -- Corrigir --> M[Atualiza e edita o resumo]
    L -- Desfazer --> N[Exclui o lançamento]
```

## Permissões e segurança

- As permissões são consultadas a cada mensagem e a cada botão. Registrar exige `finance.create`; corrigir, `finance.update`; desfazer, `finance.delete`; `/ultimos`, `finance.view`.
- Quem não tem `finance.delete` confirma antes de gravar, porque não conseguiria desfazer.
- O link de conexão é de uso único e vale por 10 minutos. Só o hash do código é guardado. Uma conta usa uma conversa por vez.
- O bot só responde em conversas privadas.
- O webhook não usa sessão nem CSRF. Ele exige o segredo no cabeçalho `X-Telegram-Bot-Api-Secret-Token` e rejeita tudo quando o segredo não está configurado.
- O Telegram reenvia mensagens sem confirmação. O `update_id` é gravado na mesma transação do lançamento, para não registrar duas vezes.
- Descrições e valores passam pelos servidores do Telegram.

## Cartão de crédito

O bot ainda não registra compras no cartão. Mensagens com parcelas (`3x`), "no crédito", "no cartão" ou o nome de um cartão do ambiente recebem um aviso e só viram despesa comum se a pessoa confirmar. O pagamento da fatura já gera uma despesa, e o gasto contaria duas vezes.

## Configuração

1. Crie o bot com o [@BotFather](https://t.me/BotFather) e copie o token.
2. Preencha o `.env`. O usuário do bot vai sem `@`, e o segredo pode ser gerado com `openssl rand -hex 32`.

    ```dotenv
    TELEGRAM_BOT_TOKEN=
    TELEGRAM_BOT_USERNAME=
    TELEGRAM_WEBHOOK_SECRET=
    ```

3. No servidor, com `APP_URL` em HTTPS, execute:

    ```bash
    php artisan migrate
    php artisan config:cache
    php artisan telegram:webhook
    ```

4. Abra Configurações e toque em **Conectar Telegram**.

Sem token e usuário, a seção não aparece. Execute `telegram:webhook` de novo se o endereço ou o segredo mudar; `--remove` desliga o recebimento.

Para desenvolver sem endereço público, use `php artisan telegram:poll` com um segundo bot: um bot com webhook registrado não aceita busca de mensagens.

## Código

- `HandleTelegramUpdate`: fluxo completo, igual para webhook e busca.
- `TelegramEntryParser`: leitura do texto, sem banco ou rede.
- `SuggestEntryCategory`: regras de categoria.
- `ConnectTelegram` e `TelegramConnection`: vínculo e tela de Configurações.
- `TelegramClient`: chamadas à API, sem expor o token em erros.

A validação e a gravação usam `EntryRules` e `SaveEntry`, as mesmas dos formulários.
