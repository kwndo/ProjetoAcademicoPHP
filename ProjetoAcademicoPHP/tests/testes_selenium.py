"""Testes funcionais do Sistema Catálogo com Selenium WebDriver.

Use uma instância local de testes com banco descartável. O catálogo inicial
do usuário administrador deve estar vazio para o cenário de remoção do último
produto. Informe as credenciais em CATALOGO_EMAIL e CATALOGO_SENHA.

Exemplo:
    python testes_selenium.py --base-url http://127.0.0.1:8080/sistema-catalogo --output evidencias

Dependência: Selenium 4. Use --browser edge para Microsoft Edge ou o padrão
Chrome. --binary e --driver permitem indicar executáveis locais, se necessário.
--browser-arg=--opcao permite adicionar opções do navegador ao ambiente de teste.
"""

import argparse
import json
import os
import platform
import secrets
import time
from dataclasses import asdict, dataclass, field
from datetime import datetime, timedelta, timezone
from pathlib import Path
from urllib.parse import urlsplit

import selenium
from selenium import webdriver
from selenium.common.exceptions import TimeoutException, WebDriverException
from selenium.webdriver.chrome.service import Service as ChromeService
from selenium.webdriver.common.by import By
from selenium.webdriver.edge.service import Service as EdgeService
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait


BRASILIA = timezone(timedelta(hours=-3))
USER_LIST = "usuarios/index.php"
PRODUCT_LIST = "produtos/index.php"
SUCCESS_NOTICE = ".alert-success"
ERROR_NOTICE = ".alert-danger"


class CasoReprovado(Exception):
    """O comportamento observado diverge do critério esperado."""


class CasoBloqueado(Exception):
    """Uma precondição impediu a avaliação do cenário."""


@dataclass
class Caso:
    id: str
    group: str
    feature: str
    procedure: str
    expected: str
    observed: str = ""
    status: str = ""
    screenshots: list[str] = field(default_factory=list)
    seconds: float = 0.0


class CatalogoSuite:
    def __init__(self, browser, base_url, output, email, senha):
        self.browser = browser
        self.base_url = base_url.rstrip("/")
        self.output = output
        self.email = email
        self.senha = senha
        self.run_id = secrets.token_hex(3).upper()
        self.user_name = f"Usuário QA {self.run_id}"
        self.user_updated = f"Usuário QA {self.run_id} Revisado"
        self.user_email = f"qa.{self.run_id.lower()}@example.test"
        self.user_updated_email = f"qa.{self.run_id.lower()}.rev@example.test"
        self.product_name = f"Caderno QA {self.run_id}"
        self.product_updated = f"Caderno QA {self.run_id} Revisado"
        self.product_description = "Caderno de capa dura"
        self.product_updated_description = "Caderno de capa dura, 120 folhas"
        self.user_created = False
        self.user_edited = False
        self.product_created = False
        self.product_edited = False
        self.active_case = None
        self.results = []

    def open(self, path):
        documents = self.browser.find_elements(By.TAG_NAME, "html")
        self.browser.get(f"{self.base_url}/{path}")
        self.wait_for_document(documents[0] if documents else None)

    def path(self):
        return urlsplit(self.browser.current_url).path

    def heading(self):
        headings = self.browser.find_elements(By.CSS_SELECTOR, "h1")
        return headings[0].text if headings else ""

    def alert(self, selector):
        return " | ".join(
            element.text for element in self.browser.find_elements(By.CSS_SELECTOR, selector)
            if element.is_displayed()
        )

    def fill(self, values):
        for name, value in values.items():
            element = self.browser.find_element(By.NAME, name)
            element.clear()
            if value:
                element.send_keys(value)

    def wait_for_document(self, previous):
        wait = WebDriverWait(self.browser, 10)
        if previous is not None:
            wait.until(EC.staleness_of(previous))
        wait.until(lambda driver: driver.execute_script("return document.readyState") in {"interactive", "complete"})

    def navigate_click(self, element):
        previous = self.browser.find_element(By.TAG_NAME, "html")
        element.click()
        self.wait_for_document(previous)

    def click(self, selector):
        self.navigate_click(self.browser.find_element(By.CSS_SELECTOR, selector))

    def submit(self, expect_navigation=True):
        button = self.browser.find_element(By.CSS_SELECTOR, "form button[type=submit]")
        if expect_navigation:
            self.navigate_click(button)
        else:
            button.click()

    def login(self, senha):
        self.open("login.php")
        self.fill({"email": self.email, "senha": senha})
        self.submit()

    def row(self, needle):
        for row in self.browser.find_elements(By.CSS_SELECTOR, "table tbody tr"):
            if needle in [cell.text.strip() for cell in row.find_elements(By.TAG_NAME, "td")]:
                return row
        return None

    def screenshot(self, suffix=""):
        filename = f"{self.active_case.id}{suffix}.png"
        if filename not in self.active_case.screenshots:
            if self.browser.save_screenshot(str(self.output / filename)):
                self.active_case.screenshots.append(filename)

    def reject(self, condition, observed):
        if not condition:
            raise CasoReprovado(observed)

    def precondition(self, condition, details):
        if not condition:
            raise CasoBloqueado(details)

    def open_list(self, path, heading):
        self.open(path)
        self.precondition(self.heading() == heading, f"Listagem indisponível em {self.path()}.")

    def run(self, case, action):
        self.active_case = case
        started = time.monotonic()
        try:
            case.observed = action()
            case.status = "Aprovado"
        except CasoReprovado as error:
            case.observed = str(error)
            case.status = "Reprovado"
        except CasoBloqueado as error:
            case.observed = str(error)
            case.status = "Bloqueado"
        except WebDriverException as error:
            case.observed = f"Execução interrompida pelo WebDriver ({type(error).__name__})."
            case.status = "Bloqueado"
        try:
            self.screenshot()
        except WebDriverException:
            pass
        case.seconds = round(time.monotonic() - started, 2)
        self.results.append(case)
        print(f"{case.id} | {case.status} | {case.observed}", flush=True)

    def valid_login(self):
        self.open("login.php")
        self.browser.delete_all_cookies()
        self.login(self.senha)
        heading = self.heading()
        observed = f"Página {self.path()} com o título «{heading}»."
        module_links = self.browser.find_elements(
            By.CSS_SELECTOR, 'a[href="usuarios/index.php"],a[href="produtos/index.php"]'
        )
        self.reject(self.path().endswith("/dashboard.php") and heading.startswith("Bem-vindo,")
                    and len(module_links) == 2, observed)
        return f"{observed} O painel exibiu os dois módulos."

    def invalid_login(self):
        self.open("login.php")
        self.browser.delete_all_cookies()
        self.login(f"Invalida-{secrets.token_hex(8)}")
        msg = self.alert(ERROR_NOTICE)
        observed = f"Página {self.path()} e aviso «{msg or 'ausente'}»."
        self.reject(self.path().endswith("/login.php") and msg == "E-mail ou senha inválidos.", observed)
        return observed

    def user_create(self):
        self.open("login.php")
        if self.path().endswith("/login.php"):
            self.login(self.senha)
        self.open_list(USER_LIST, "Gerenciar usuários")
        self.click('a[href="criar.php"]')
        test_password = f"Qa-{secrets.token_hex(8)}"
        self.fill({"nome": self.user_name, "email": self.user_email,
                   "senha": test_password, "confirmar_senha": test_password})
        self.submit()
        msg = self.alert(SUCCESS_NOTICE) or self.alert(ERROR_NOTICE)
        row = self.row(self.user_email)
        self.user_created = row is not None and self.user_name in row.text
        observed = f"Aviso «{msg or 'ausente'}». Conta {'encontrada' if self.user_created else 'ausente'} na lista."
        self.reject(self.user_created and msg == "Usuário cadastrado com sucesso!", observed)
        return observed

    def user_read(self):
        self.precondition(self.user_created, "A conta de teste não foi criada no caso USR-01.")
        self.open_list(USER_LIST, "Gerenciar usuários")
        row = self.row(self.user_email)
        self.reject(row is not None and self.user_name in row.text, "A conta criada não foi encontrada na listagem reaberta.")
        fields = row.find_elements(By.TAG_NAME, "td")
        self.reject(len(fields) >= 4 and fields[0].text.isdigit() and fields[3].text,
                    "Linha localizada com ID ou data de cadastro ausente.")
        return f"A lista reaberta mostrou ID {fields[0].text}, nome, e-mail e data de cadastro {fields[3].text}."

    def user_update(self):
        self.precondition(self.user_created, "A conta de teste não foi criada no caso USR-01.")
        self.open_list(USER_LIST, "Gerenciar usuários")
        row = self.row(self.user_email)
        self.precondition(row is not None, "A conta original não estava disponível para edição.")
        self.navigate_click(row.find_element(By.LINK_TEXT, "Editar"))
        self.fill({"nome": self.user_updated, "email": self.user_updated_email})
        self.submit()
        msg = self.alert(SUCCESS_NOTICE) or self.alert(ERROR_NOTICE)
        self.screenshot()
        self.open_list(USER_LIST, "Gerenciar usuários")
        row = self.row(self.user_updated_email)
        self.user_edited = row is not None and self.user_updated in row.text
        old_row = self.row(self.user_email)
        observed = (f"Aviso «{msg or 'ausente'}». Após reabrir a lista, os novos dados "
                    f"{'estavam presentes' if self.user_edited else 'estavam ausentes'} e o e-mail anterior "
                    f"{'sumiu' if old_row is None else 'continuou visível'}.")
        self.reject(self.user_edited and old_row is None and msg == "Usuário atualizado com sucesso!", observed)
        return observed

    def confirm_delete(self, row):
        previous = self.browser.find_element(By.TAG_NAME, "html")
        row.find_element(By.CSS_SELECTOR, 'form button[type="submit"]').click()
        alert = WebDriverWait(self.browser, 5).until(EC.alert_is_present())
        prompt = alert.text
        alert.accept()
        try:
            self.wait_for_document(previous)
        except TimeoutException as error:
            raise CasoReprovado("A tabela não mudou após a confirmação da exclusão.") from error
        return prompt

    def user_delete(self):
        self.precondition(self.user_created, "A conta de teste não foi criada no caso USR-01.")
        self.open_list(USER_LIST, "Gerenciar usuários")
        email = self.user_updated_email if self.user_edited else self.user_email
        row = self.row(email)
        self.precondition(row is not None, "A conta de teste não estava disponível para exclusão.")
        prompt = self.confirm_delete(row)
        msg = self.alert(SUCCESS_NOTICE) or self.alert(ERROR_NOTICE)
        status = self.browser.execute_script(
            "return performance.getEntriesByType('navigation')[0]?.responseStatus || null;"
        )
        if not msg and self.path().endswith("/excluir.php"):
            msg = self.browser.find_element(By.TAG_NAME, "body").text.strip()
        self.screenshot()
        self.open_list(USER_LIST, "Gerenciar usuários")
        removed = self.row(email) is None
        self.screenshot("-listagem")
        response = f"Resposta HTTP {status} " if status else "Resposta "
        observed = (f"Diálogo «{prompt}». {response}«{msg or 'aviso ausente'}». A conta "
                    f"{'sumiu da listagem reaberta' if removed else 'permaneceu na listagem reaberta'}.")
        self.reject(removed and msg == "Usuário excluído com sucesso!", observed)
        return observed

    def product_create(self):
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        self.click('a[href="criar.php"]')
        self.fill({"nome": self.product_name, "descricao": self.product_description, "preco": "49,90"})
        self.submit()
        success = self.alert(SUCCESS_NOTICE)
        msg = success or self.alert(ERROR_NOTICE)
        row = self.row(self.product_name)
        self.product_created = row is not None
        fields_match = row is not None and "R$ 49,90" in row.text and self.product_description in row.text
        observed = (f"Item {'visível com descrição e R$ 49,90' if fields_match else 'ausente ou com dados divergentes'}. "
                    f"Aviso de confirmação «{msg or 'ausente'}».")
        self.reject(fields_match and bool(success), observed)
        return observed

    def product_read(self):
        self.precondition(self.product_created, "O produto de teste não apareceu após o caso PRO-01.")
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        row = self.row(self.product_name)
        self.reject(row is not None, "O produto criado não apareceu na listagem reaberta.")
        fields = row.find_elements(By.TAG_NAME, "td")
        self.reject(len(fields) >= 6 and fields[1].text.isdigit() and fields[3].text == self.product_description
                    and fields[4].text == "R$ 49,90" and bool(fields[5].text), "A linha do item mostrou dados incompletos ou diferentes.")
        return f"A lista reaberta mostrou o item ID {fields[1].text}, nome, descrição, preço R$ 49,90 e data de cadastro."

    def product_update(self):
        self.precondition(self.product_created, "O produto de teste não apareceu após o caso PRO-01.")
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        row = self.row(self.product_name)
        self.precondition(row is not None, "O item de teste não estava disponível para edição.")
        self.navigate_click(row.find_element(By.LINK_TEXT, "Editar"))
        self.fill({"nome": self.product_updated, "descricao": self.product_updated_description, "preco": "59,50"})
        self.submit()
        msg = self.alert(SUCCESS_NOTICE) or self.alert(ERROR_NOTICE)
        self.screenshot()
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        row = self.row(self.product_updated)
        self.product_edited = row is not None
        fields_match = row is not None and self.product_updated_description in row.text and "R$ 59,50" in row.text
        observed = (f"Aviso «{msg or 'ausente'}». Após reabrir a lista, "
                    f"os dados atualizados {'incluíam novo nome, descrição e R$ 59,50' if fields_match else 'estavam divergentes'}."
                    )
        self.reject(fields_match and self.row(self.product_name) is None and msg == "Produto atualizado com sucesso!", observed)
        return observed

    def product_delete(self):
        self.precondition(self.product_created, "O produto de teste não apareceu após o caso PRO-01.")
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        self.precondition(len(self.browser.find_elements(By.CSS_SELECTOR, "table tbody tr")) == 1,
                          "O cenário requer que o item de teste seja o único no catálogo do administrador.")
        name = self.product_updated if self.product_edited else self.product_name
        row = self.row(name)
        self.precondition(row is not None, "O único item do catálogo não é o item de teste.")
        prompt = self.confirm_delete(row)
        msg = self.alert(SUCCESS_NOTICE)
        empty_notice = self.alert(".alert-info")
        self.screenshot()
        self.open_list(PRODUCT_LIST, "Produtos e serviços")
        removed = self.row(name) is None and self.alert(".alert-info") == "Nenhum produto cadastrado."
        observed = (f"Diálogo «{prompt}». A lista {'ficou vazia' if removed else 'não ficou vazia'}. "
                    f"Aviso da lista «{empty_notice or 'ausente'}». Confirmação de exclusão «{msg or 'ausente'}».")
        self.reject(removed and msg == "Produto excluído com sucesso!", observed)
        return observed

    def create_form(self, list_path, heading):
        self.open_list(list_path, heading)
        self.click('a[href="criar.php"]')

    def native_validation(self, field, state):
        element = self.browser.find_element(By.NAME, field)
        previous_url = self.browser.current_url
        self.submit(expect_navigation=False)
        stayed = self.browser.current_url == previous_url and not EC.staleness_of(element)(self.browser)
        if not stayed:
            raise CasoReprovado(f"O formulário foi enviado com o campo {field} inválido.")
        matches, msg = self.browser.execute_script(
            "return [arguments[0].validity[arguments[1]], arguments[0].validationMessage]",
            element, state,
        )
        observed = (f"Campo {field} {'recusado' if matches else 'aceito'}. "
                    f"Mensagem do navegador «{msg or 'ausente'}». O formulário permaneceu aberto.")
        self.reject(matches and bool(msg), observed)
        return observed

    def user_native_validation(self, name, email, field, state):
        self.create_form(USER_LIST, "Gerenciar usuários")
        password = f"Qa-{secrets.token_hex(8)}"
        self.fill({"nome": name, "email": email, "senha": password, "confirmar_senha": password})
        return self.native_validation(field, state)

    def server_validation(self, list_path, key, error_text):
        msg = self.alert(ERROR_NOTICE)
        on_form = self.path().endswith("/criar.php")
        self.screenshot()
        self.open(list_path)
        uncreated = self.row(key) is None
        observed = (f"O sistema {'manteve o formulário' if on_form else 'saiu do formulário'} e mostrou «{msg or 'aviso ausente'}». "
                    f"A listagem {'não contém' if uncreated else 'contém'} o registro inválido.")
        self.reject(on_form and error_text in msg and uncreated, observed)
        return observed

    def mismatched_passwords(self):
        self.create_form(USER_LIST, "Gerenciar usuários")
        invalid_email = f"validacao.{self.run_id.lower()}@example.test"
        self.fill({"nome": "Validação QA", "email": invalid_email, "senha": "Senha-QA-01", "confirmar_senha": "Senha-QA-02"})
        self.submit()
        return self.server_validation(USER_LIST, invalid_email, "As senhas não são iguais.")

    def missing_price(self):
        self.create_form(PRODUCT_LIST, "Produtos e serviços")
        self.fill({"nome": f"Validação QA {self.run_id}", "descricao": "Campo de preço em branco"})
        return self.native_validation("preco", "valueMissing")

    def invalid_price(self):
        self.create_form(PRODUCT_LIST, "Produtos e serviços")
        name = f"Validação QA {self.run_id}"
        self.fill({"nome": name, "descricao": "Preço com três casas decimais", "preco": "49,999"})
        self.submit()
        return self.server_validation(PRODUCT_LIST, name, "Informe um preço válido, com até duas casas decimais.")

    def execute(self):
        cases = [
            (Caso("AUT-01", "Autenticação", "Login com credenciais válidas", "Abrir o login, informar a conta administradora de teste e clicar em Entrar.",
                  "O painel abre, exibe a saudação e mostra os dois módulos."), self.valid_login),
            (Caso("AUT-02", "Autenticação", "Login com senha inválida", "Limpar a sessão, informar o e-mail válido e uma senha incorreta, depois clicar em Entrar.",
                  "O login permanece aberto e informa que o e-mail ou a senha é inválido."), self.invalid_login),
            (Caso("USR-01", "CRUD de usuários", "Create · Cadastro", "Entrar como administrador, clicar em Novo usuário, preencher nome, e-mail e senha confirmada e salvar.",
                  "O sistema confirma o cadastro e lista o novo usuário com nome e e-mail."), self.user_create),
            (Caso("USR-02", "CRUD de usuários", "Read · Listagem", "Reabrir Gerenciar usuários e procurar a conta criada pelo seu e-mail.",
                  "A tabela mostra ID, nome, e-mail e data de cadastro do usuário."), self.user_read),
            (Caso("USR-03", "CRUD de usuários", "Update · Edição", "Clicar em Editar na conta de teste, substituir nome e e-mail, salvar e reabrir a lista.",
                  "O sistema confirma a atualização e a listagem mantém os novos dados."), self.user_update),
            (Caso("USR-04", "CRUD de usuários", "Delete · Exclusão", "Clicar em Excluir na conta de teste, confirmar o diálogo e reabrir a lista.",
                  "O sistema confirma a exclusão e o usuário deixa de aparecer na lista."), self.user_delete),
            (Caso("PRO-01", "CRUD de produtos", "Create · Cadastro", "Clicar em Novo item, preencher nome e descrição de um caderno de teste, informar 49,90 e salvar.",
                  "A lista mostra o item com descrição e R$ 49,90, e o sistema confirma a inclusão."), self.product_create),
            (Caso("PRO-02", "CRUD de produtos", "Read · Listagem", "Reabrir Produtos e serviços e localizar o caderno de teste pelo nome.",
                  "A lista apresenta ID, nome, descrição, preço R$ 49,90 e data de cadastro."), self.product_read),
            (Caso("PRO-03", "CRUD de produtos", "Update · Edição", "Editar o caderno, alterar nome, descrição e preço para 59,50, salvar e reabrir a lista.",
                  "O sistema confirma a atualização e a lista conserva as alterações, incluindo R$ 59,50."), self.product_update),
            (Caso("PRO-04", "CRUD de produtos", "Delete · Exclusão do último item", "Em um catálogo com apenas o produto de teste, clicar em Excluir, confirmar e reabrir a lista.",
                  "O item é removido, a lista fica vazia e o sistema confirma a exclusão."), self.product_delete),
            (Caso("VAL-01", "Validação", "Usuário · Nome obrigatório", "Preencher e-mail e senha válidos, manter o nome em branco e tentar salvar.",
                  "O navegador bloqueia o envio e indica que o nome deve ser preenchido."),
             lambda: self.user_native_validation("", f"val.{self.run_id.lower()}@example.test", "nome", "valueMissing")),
            (Caso("VAL-02", "Validação", "Usuário · Formato do e-mail", "Preencher os demais campos normalmente, informar o e-mail sem arroba e tentar salvar.",
                  "O navegador rejeita o formato, exibe mensagem e mantém o formulário aberto."),
             lambda: self.user_native_validation("Validação QA", "emailinvalido", "email", "typeMismatch")),
            (Caso("VAL-03", "Validação", "Usuário · Confirmação de senha", "Preencher todos os campos com formato válido, usar duas senhas diferentes e enviar.",
                  "A aplicação explica a divergência, mantém o formulário e não cadastra a conta."), self.mismatched_passwords),
            (Caso("VAL-04", "Validação", "Produto · Preço obrigatório", "Preencher nome e descrição, deixar o preço em branco e tentar salvar.",
                  "O navegador impede o envio e indica que o campo de preço é obrigatório."), self.missing_price),
            (Caso("VAL-05", "Validação", "Produto · Casas decimais do preço", "Preencher nome e descrição, digitar 49,999 no campo de preço e enviar.",
                  "A aplicação informa o limite de duas casas decimais e não cria o produto."), self.invalid_price),
        ]
        for case, action in cases:
            self.run(case, action)
        return [asdict(case) for case in self.results]


def start_browser(args):
    if args.browser == "edge":
        factory, options, service_type = webdriver.Edge, webdriver.EdgeOptions(), EdgeService
    else:
        factory, options, service_type = webdriver.Chrome, webdriver.ChromeOptions(), ChromeService
    if args.binary:
        options.binary_location = str(args.binary)
    options.add_argument("--headless=new")
    options.add_argument("--window-size=1366,900")
    options.add_argument("--lang=pt-BR")
    options.add_experimental_option("prefs", {"intl.accept_languages": "pt-BR,pt,en"})
    for argument in args.browser_arg:
        options.add_argument(argument)
    service = service_type(executable_path=str(args.driver)) if args.driver else service_type()
    return factory(service=service, options=options)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--base-url", default="http://127.0.0.1:8080/sistema-catalogo")
    parser.add_argument("--output", type=Path, default=Path("evidencias"))
    parser.add_argument("--browser", choices=("chrome", "edge"), default="chrome")
    parser.add_argument("--binary", type=Path)
    parser.add_argument("--driver", type=Path)
    parser.add_argument("--browser-arg", action="append", default=[], metavar="OPÇÃO",
                        help="Opção adicional do navegador. Use --browser-arg=--opcao e repita se necessário.")
    args = parser.parse_args()
    if urlsplit(args.base_url).hostname not in {"127.0.0.1", "localhost", "::1"}:
        parser.error("Use a URL da instância de testes em loopback.")
    email = os.environ.get("CATALOGO_EMAIL")
    senha = os.environ.get("CATALOGO_SENHA")
    if not email or not senha:
        parser.error("Defina CATALOGO_EMAIL e CATALOGO_SENHA com a conta administradora de testes.")
    args.output.mkdir(parents=True, exist_ok=True)
    started = datetime.now(BRASILIA)
    browser = start_browser(args)
    try:
        browser.set_page_load_timeout(25)
        capabilities = browser.capabilities
        suite = CatalogoSuite(browser, args.base_url, args.output, email, senha)
        cases = suite.execute()
    finally:
        browser.quit()
    result = {
        "environment": {
            "base_url": args.base_url,
            "started_at": started.isoformat(timespec="seconds"),
            "finished_at": datetime.now(BRASILIA).isoformat(timespec="seconds"),
            "python": platform.python_version(),
            "selenium": selenium.__version__,
            "browser": capabilities.get("browserName", args.browser),
            "browser_version": capabilities.get("browserVersion", ""),
            "platform": platform.platform(),
            "run_id": suite.run_id,
        },
        "cases": cases,
    }
    (args.output / "resultados.json").write_text(json.dumps(result, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return int(any(case["status"] != "Aprovado" for case in cases))


if __name__ == "__main__":
    raise SystemExit(main())
