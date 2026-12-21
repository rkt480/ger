                      <?php if ($isAdmin): ?>
                        <details class="manager-client-menu">
                          <summary aria-label="Opções da carteira <?= htmlspecialchars((string) $client['name']) ?>" title="Opções da carteira">•••</summary>
                          <form method="post" action="delete-manager-client.php" onsubmit="return confirm('Excluir esta carteira? Os grupos serão desvinculados e os históricos preservados.');">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                            <input type="hidden" name="client_id" value="<?= $clientId ?>" />
                            <button type="submit" class="danger"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3" /></svg><span>Excluir carteira</span></button>
                          </form>
                        </details>
                      <?php endif; ?>
