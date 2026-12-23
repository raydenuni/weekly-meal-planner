        <p>This deletes their likes, dislikes, allergies and meal ratings. It can't be undone.</p>
        <form method="post" action="/profiles/<?= $id ?>/remove">
            <button class="danger">Remove</button>
        </form>
        <p><a href="/profiles/<?= $id ?>">Keep this profile</a></p>
