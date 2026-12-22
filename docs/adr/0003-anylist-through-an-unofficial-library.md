# AnyList through an unofficial library, with copying as the fallback

The household shops with AnyList, so the app won't build a competing shopping app. We found no public AnyList API, only unofficial libraries that use private endpoints and the owner's login, and these could stop working at any time. Copying the list as text therefore ships first and always stays available. Sending comes later, only after a person approves the list, and the login is kept as a server secret outside the repository.
